<?php

namespace App\Services\Sofa;

use App\Enums\DataSource;
use App\Models\HardwareModel;
use App\Models\MajorOperatingSystem;
use App\Models\MinorOperatingSystem;
use App\Models\User;
use App\Notifications\MajorVersionAwaitingApproval;
use App\Support\SofaSyncContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * Brings macOS versions and hardware models up to date with the SOFA feed.
 *
 * Rules (see CLAUDE.md, "SOFA sync"):
 * - Rows marked `manual` (maintained in the admin panel) are never changed.
 *   Where SOFA differs, an audit log entry notes it once per new SOFA value.
 * - Rows are matched by version (macOS) or model identifier (hardware), never
 *   by name, so the sync does not create duplicates.
 * - New major versions are created inactive and have to be approved by an admin.
 * - Only releases of the last `nudge.sofa.max_age_days` days are synced.
 * - Nothing is ever deleted. All changes of a run are written in one transaction.
 */
final class SofaSync
{
    public const HASH_CACHE_KEY = 'sofa-sync:update-hash';

    /** @var array<string, MajorOperatingSystem> keyed by version */
    private array $majors = [];

    /** @var list<array{model: Model, values: array<string, mixed>, message: string}> */
    private array $differences = [];

    public function __construct(private readonly ?SofaFeed $feed = null) {}

    public function run(bool $dryRun = false, bool $force = false): SofaSyncResult
    {
        // Older releases stay as the seeders have them: SOFA's history has gaps and
        // placeholder dates, and old releases are no longer targeted anyway.
        $feed = $this->feed ?? SofaFeed::fetch((string) config('nudge.sofa.url'), self::cutoff());

        if (! $force && ! $dryRun && Cache::get(self::HASH_CACHE_KEY) === $feed->updateHash) {
            return new SofaSyncResult(feedUnchanged: true);
        }

        $result = new SofaSyncResult(dryRun: $dryRun);
        $result->warnings = $feed->warnings;
        $this->differences = [];

        DB::beginTransaction();

        try {
            SofaSyncContext::run(function () use ($feed, $result) {
                $this->syncMajors($feed, $result);
                $this->syncMinors($feed, $result);
                $this->syncHardwareModels($feed, $result);
            });

            if ($dryRun) {
                DB::rollBack();
            } else {
                $this->recordDifferences($result);

                if ($result->hasChanges()) {
                    activity('audit')
                        ->event('sofa_synced')
                        ->withProperties(['changes' => count($result->changes)])
                        ->log('macOS versions and hardware models synced with SOFA');
                }

                DB::commit();
            }
        } catch (Throwable $e) {
            DB::rollBack();

            throw $e;
        }

        if (! $dryRun) {
            Cache::forever(self::HASH_CACHE_KEY, $feed->updateHash);

            if ($result->newMajors !== []) {
                Notification::send(User::all(), new MajorVersionAwaitingApproval($result->newMajors));
            }
        }

        return $result;
    }

    public static function cutoff(): string
    {
        return now()->subDays((int) config('nudge.sofa.max_age_days'))->format('Y-m-d');
    }

    private function syncMajors(SofaFeed $feed, SofaSyncResult $result): void
    {
        $this->majors = MajorOperatingSystem::all()->keyBy('version')->all();
        $newestKnown = collect(array_keys($this->majors))->map(fn ($v) => (int) $v)->max() ?? 0;

        foreach ($feed->majors as $version => $sofaMajor) {
            $version = (string) $version;

            // Older majors that were never in the database are not of interest.
            if (isset($this->majors[$version]) || (int) $version <= $newestKnown) {
                continue;
            }

            $major = MajorOperatingSystem::create([
                'name' => "macOS {$version} {$sofaMajor['name']}",
                'version' => $version,
                'about_update_url' => config('nudge.major.about_update_url'),
                'major_upgrade_app_path' => "/Applications/Install macOS {$sofaMajor['name']}.app",
                'is_active' => false,
                'source' => DataSource::Sofa,
            ]);

            $this->majors[$version] = $major;
            $result->newMajors[] = $major->name;
            $result->changes[] = "Added major version {$major->name} (inactive, waiting for approval)";
        }
    }

    private function syncMinors(SofaFeed $feed, SofaSyncResult $result): void
    {
        $existing = MinorOperatingSystem::all()->keyBy('version');
        $cutoff = self::cutoff();

        foreach ($feed->majors as $majorVersion => $sofaMajor) {
            $major = $this->majors[(string) $majorVersion] ?? null;

            if (is_null($major)) {
                continue;
            }

            foreach ($sofaMajor['releases'] as $release) {
                if ($release['release_date'] < $cutoff) {
                    continue;
                }

                /** @var MinorOperatingSystem|null $minor */
                $minor = $existing->get($release['version']);

                if (is_null($minor)) {
                    MinorOperatingSystem::create([
                        'major_operating_system_id' => $major->id,
                        'version' => $release['version'],
                        'release_date' => $release['release_date'],
                        'about_update_url' => $release['about_update_url'] ?? '',
                        'source' => DataSource::Sofa,
                    ]);

                    $result->changes[] = "Added macOS {$release['version']} (released {$release['release_date']})";

                    continue;
                }

                $wanted = ['release_date' => $release['release_date']];

                // Keep an existing link when SOFA has none (or only Apple's generic overview).
                if (! is_null($release['about_update_url'])) {
                    $wanted['about_update_url'] = $release['about_update_url'];
                }

                if ($minor->major_operating_system_id !== $major->id) {
                    $wanted['major_operating_system_id'] = $major->id;
                }

                $this->apply($minor, $wanted, "macOS {$minor->version}", $result);
            }
        }
    }

    private function syncHardwareModels(SofaFeed $feed, SofaSyncResult $result): void
    {
        $newest = $feed->newestMajor();
        $rows = HardwareModel::all();
        $known = [];

        // Existing rows: update the highest supported major version.
        foreach ($rows as $row) {
            $identifiers = collect($row->model_identifier ?? [])->map(fn ($id) => trim((string) $id))->filter();
            $known = array_merge($known, $identifiers->all());

            $caps = $identifiers
                ->filter(fn ($id) => isset($feed->models[$id]))
                ->map(fn ($id) => $feed->models[$id]['max_major'])
                ->unique();

            if ($caps->isEmpty()) {
                continue; // too old for SOFA, or unknown to it
            }

            if ($caps->count() > 1) {
                $result->warnings[] = "Skipped hardware model {$row->name}: SOFA lists different maximum versions for its identifiers.";

                continue;
            }

            $capId = $this->capId($caps->first(), $newest, $row->name, $result);

            if ($capId !== false) {
                $this->apply($row, ['max_major_operating_system' => $capId], "hardware model {$row->name}", $result);
            }
        }

        // Identifiers SOFA knows and no row has yet: one new row per marketing name.
        $new = collect($feed->models)->except($known)->groupBy('name', preserveKeys: true);

        foreach ($new as $name => $models) {
            $this->addHardwareModel((string) $name, $models, $newest, $rows, $result);
        }
    }

    /**
     * @param  Collection<string, array{name: string, max_major: string, board_identifiers: list<string>}>  $models
     * @param  Collection<int, HardwareModel>  $rows
     */
    private function addHardwareModel(string $name, Collection $models, string $newest, Collection $rows, SofaSyncResult $result): void
    {
        if ($models->pluck('max_major')->unique()->count() > 1) {
            $result->warnings[] = "Skipped new hardware model {$name}: SOFA lists different maximum versions for its identifiers.";

            return;
        }

        $capId = $this->capId($models->first()['max_major'], $newest, $name, $result);

        if ($capId === false) {
            return;
        }

        $identifiers = $models->keys()->values()->all();
        $boards = $models->pluck('board_identifiers')->flatten()->unique()->values()->all();
        $sameName = $rows->firstWhere('name', $name);

        // A row with the same name gets the new identifiers, unless it is maintained manually.
        if ($sameName && ! $sameName->isManual() && $sameName->max_major_operating_system == $capId) {
            $sameName->update([
                'model_identifier' => array_values(array_unique([...$sameName->model_identifier ?? [], ...$identifiers])),
                'board_identifier' => array_values(array_unique([...$sameName->board_identifier ?? [], ...$boards])),
                'source' => DataSource::Sofa,
            ]);

            $result->changes[] = 'Added '.implode(', ', $identifiers)." to hardware model {$name}";

            return;
        }

        $row = HardwareModel::create([
            'name' => $sameName ? "{$name} (".implode(', ', $identifiers).')' : $name,
            'model_identifier' => $identifiers,
            'board_identifier' => $boards,
            'max_major_operating_system' => $capId,
            'source' => DataSource::Sofa,
        ]);

        $rows->push($row);
        $result->changes[] = "Added hardware model {$row->name} (".implode(', ', $identifiers).')';
    }

    /**
     * The id to store as a model's maximum major version: null when it supports the
     * newest one, false when that major version is not in the database.
     */
    private function capId(string $maxMajor, string $newest, string $name, SofaSyncResult $result): int|null|false
    {
        if ($maxMajor === $newest) {
            return null;
        }

        if (! isset($this->majors[$maxMajor])) {
            $result->warnings[] = "Skipped hardware model {$name}: macOS {$maxMajor} is not in the database.";

            return false;
        }

        return $this->majors[$maxMajor]->id;
    }

    /**
     * Updates a seeder or SOFA row, or notes the difference for a manual one.
     *
     * @param  array<string, mixed>  $values
     */
    private function apply(Model $model, array $values, string $label, SofaSyncResult $result): void
    {
        $changed = collect($values)->filter(fn ($value, $key) => $this->normalize($model, $key, $model->getAttribute($key)) !== $this->normalize($model, $key, $value));

        if ($changed->isEmpty()) {
            return;
        }

        $description = $changed->map(fn ($value, $key) => "{$key}: ".$this->display($model, $key, $model->getAttribute($key)).' → '.$this->display($model, $key, $value))->implode(', ');

        if ($model->isManual()) {
            $message = "SOFA differs from manual entry {$label} ({$description})";
            $result->differences[] = $message;
            $this->differences[] = ['model' => $model, 'values' => $changed->all(), 'message' => $message];

            return;
        }

        $model->update([...$changed->all(), 'source' => DataSource::Sofa]);
        $result->changes[] = "Updated {$label} ({$description})";
    }

    private function normalize(Model $model, string $key, mixed $value): ?string
    {
        if ($key === 'release_date') {
            return is_null($value) ? null : substr((string) ($value instanceof \DateTimeInterface ? $value->format('Y-m-d') : $value), 0, 10);
        }

        return is_null($value) || $value === '' ? null : (string) $value;
    }

    private function display(Model $model, string $key, mixed $value): string
    {
        if ($key === 'max_major_operating_system' || $key === 'major_operating_system_id') {
            return is_null($value) ? 'newest' : (string) (collect($this->majors)->firstWhere('id', $value)?->version ?? "#{$value}");
        }

        return $this->normalize($model, $key, $value) ?? '—';
    }

    /** Notes each difference to a manual entry once, until SOFA's value changes again. */
    private function recordDifferences(SofaSyncResult $result): void
    {
        foreach ($this->differences as ['model' => $model, 'values' => $values, 'message' => $message]) {
            $key = 'sofa-sync:difference:'.$model->getMorphClass().':'.$model->getKey();
            $hash = hash('sha256', json_encode($values));

            if (Cache::get($key) === $hash) {
                continue;
            }

            activity('audit')
                ->performedOn($model)
                ->event('sofa_differs')
                ->withProperties(['sofa' => $values])
                ->log($message);

            Cache::forever($key, $hash);
        }
    }
}
