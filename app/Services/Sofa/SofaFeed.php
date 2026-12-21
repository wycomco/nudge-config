<?php

namespace App\Services\Sofa;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/**
 * The macOS data feed of SOFA (https://sofa.macadmins.io), parsed and validated.
 *
 * Everything in here ends up on customer Macs, so the feed is treated as
 * untrusted: unexpected structure aborts the sync, single entries that look
 * wrong are dropped with a warning.
 */
final class SofaFeed
{
    /** Apple's generic "security releases" overview, which SOFA links for updates without CVEs. */
    private const GENERIC_SECURITY_PAGE = '#^https://support\.apple\.com/[a-z]{2}-[a-z]{2}/100100$#';

    /** hw.model identifiers like Mac17,5 or MacBookPro16,1 (skips pseudo models like VMM-x86_64). */
    private const MODEL_IDENTIFIER = '/^[A-Za-z]+\d+,\d+$/';

    /** Version strings like 27, 27.3 or 26.7.4. */
    private const VERSION = '/^\d{1,3}(\.\d{1,3}){0,2}$/';

    /**
     * @param  array<string, array{name: string, releases: list<array{version: string, release_date: string, about_update_url: ?string}>}>  $majors  keyed by major version
     * @param  array<string, array{name: string, max_major: string, board_identifiers: list<string>}>  $models  keyed by hw.model identifier
     * @param  list<string>  $warnings
     */
    private function __construct(
        public readonly string $updateHash,
        public readonly array $majors,
        public readonly array $models,
        public readonly array $warnings,
    ) {}

    /**
     * @param  ?string  $ignoreBefore  Y-m-d; releases older than this are dropped without warnings
     */
    public static function fetch(string $url, ?string $ignoreBefore = null): self
    {
        if (! Str::startsWith($url, 'https://')) {
            throw new SofaFeedException("The SOFA feed URL must use HTTPS: {$url}");
        }

        try {
            $response = Http::timeout(30)
                ->retry(2, 1000, throw: false)
                ->withUserAgent('nudge-config SOFA sync')
                ->acceptJson()
                ->get($url);
        } catch (Throwable $e) {
            throw new SofaFeedException("The SOFA feed could not be loaded: {$e->getMessage()}", previous: $e);
        }

        if (! $response->successful()) {
            throw new SofaFeedException("The SOFA feed could not be loaded: HTTP {$response->status()}");
        }

        $data = $response->json();

        if (! is_array($data)) {
            throw new SofaFeedException('The SOFA feed is not valid JSON.');
        }

        return self::parse($data, $ignoreBefore);
    }

    public static function parse(array $data, ?string $ignoreBefore = null): self
    {
        if (! is_array($data['OSVersions'] ?? null) || $data['OSVersions'] === []
            || ! is_array($data['Models'] ?? null) || $data['Models'] === []) {
            throw new SofaFeedException('The SOFA feed has no OSVersions or Models.');
        }

        $warnings = [];
        $today = Carbon::today()->format('Y-m-d');
        $majors = [];

        foreach ($data['OSVersions'] as $osVersion) {
            // "Golden Gate 27" => name "Golden Gate", major "27"
            if (! is_string($osVersion['OSVersion'] ?? null)
                || ! preg_match('/^([A-Za-z][A-Za-z ]{0,40}) (\d{1,3})$/', $osVersion['OSVersion'], $match)) {
                throw new SofaFeedException('Unexpected OSVersion in the SOFA feed: '.json_encode($osVersion['OSVersion'] ?? null));
            }

            [, $name, $major] = $match;
            $releases = [];

            foreach ($osVersion['SecurityReleases'] ?? [] as $release) {
                $version = $release['ProductVersion'] ?? null;

                if (! is_string($version) || ! preg_match(self::VERSION, $version)
                    || ($version !== $major && ! str_starts_with($version, "{$major}."))) {
                    $warnings[] = 'Skipped release with unexpected version '.json_encode($version)." in macOS {$major}.";

                    continue;
                }

                if (($release['DeviceScope'] ?? 'universal') !== 'universal') {
                    // Requiring an update that only exists for some Macs would block all others.
                    $warnings[] = "Skipped macOS {$version}: it is not available for all Macs (device scope ".json_encode($release['DeviceScope']).').';

                    continue;
                }

                $date = self::date($release['ReleaseDate'] ?? null);

                if (is_null($date) || $date > $today || $date < '2001-01-01') {
                    $warnings[] = "Skipped macOS {$version}: implausible release date ".json_encode($release['ReleaseDate'] ?? null).'.';

                    continue;
                }

                $releases[$version] = [
                    'version' => $version,
                    'release_date' => $date,
                    'about_update_url' => self::appleSupportUrl($release['SecurityInfo'] ?? null),
                ];
            }

            $majors[$major] = ['name' => trim($name), 'releases' => self::withPlausibleDates($releases, $major, $ignoreBefore, $warnings)];
        }

        $boardIdentifiers = [];

        foreach ($data['Devices'] ?? [] as $boardIdentifier => $device) {
            if (is_string($device['DeviceID'] ?? null) && preg_match('/^[A-Za-z0-9-]{3,40}$/', (string) $boardIdentifier)) {
                $boardIdentifiers[$device['DeviceID']][] = (string) $boardIdentifier;
            }
        }

        $models = [];

        foreach ($data['Models'] as $identifier => $model) {
            if (! preg_match(self::MODEL_IDENTIFIER, (string) $identifier)) {
                continue;
            }

            $supported = array_filter($model['OSVersions'] ?? [], fn ($version) => is_int($version) && isset($majors[(string) $version]));
            $name = $model['MarketingName'] ?? null;

            if ($supported === [] || ! is_string($name) || ! preg_match('/^[\pL\pN ,.()\-"\']{2,120}$/u', $name)) {
                $warnings[] = "Skipped hardware model {$identifier}: unexpected data.";

                continue;
            }

            $models[(string) $identifier] = [
                'name' => $name,
                'max_major' => (string) max($supported),
                'board_identifiers' => $boardIdentifiers[$identifier] ?? [],
            ];
        }

        return new self(
            updateHash: is_string($data['UpdateHash'] ?? null) ? $data['UpdateHash'] : hash('sha256', json_encode($data)),
            majors: $majors,
            models: $models,
            warnings: $warnings,
        );
    }

    /**
     * Drops releases dated later than a higher version of the same major: SOFA has
     * such placeholder dates for some old releases, and a wrong date would make an
     * old release the newest one.
     *
     * @param  array<string, array{version: string, release_date: string, about_update_url: ?string}>  $releases
     * @param  ?string  $ignoreBefore  Y-m-d; older releases are dropped without warnings
     * @param  list<string>  $warnings
     * @return list<array{version: string, release_date: string, about_update_url: ?string}>
     */
    private static function withPlausibleDates(array $releases, string $major, ?string $ignoreBefore, array &$warnings): array
    {
        uksort($releases, fn ($a, $b) => version_compare($b, $a));

        $earliestHigher = null;
        $plausible = [];

        foreach ($releases as $version => $release) {
            $relevant = is_null($ignoreBefore) || $release['release_date'] >= $ignoreBefore;

            if (! is_null($earliestHigher) && $release['release_date'] > $earliestHigher) {
                if ($relevant) {
                    $warnings[] = "Skipped macOS {$version}: its release date {$release['release_date']} is later than that of a newer macOS {$major} release.";
                }

                continue;
            }

            $earliestHigher = is_null($earliestHigher) ? $release['release_date'] : min($earliestHigher, $release['release_date']);

            if ($relevant) {
                $plausible[] = $release;
            }
        }

        return $plausible;
    }

    public function newestMajor(): string
    {
        return (string) max(array_map('intval', array_keys($this->majors)));
    }

    private static function date(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        try {
            return Carbon::parse($value)->utc()->format('Y-m-d');
        } catch (Throwable) {
            return null;
        }
    }

    /** Only Apple support pages are passed on to Nudge; the generic overview counts as none. */
    private static function appleSupportUrl(mixed $url): ?string
    {
        if (! is_string($url) || ! preg_match('#^https://support\.apple\.com/[A-Za-z0-9/_.-]+$#', $url)) {
            return null;
        }

        return preg_match(self::GENERIC_SECURITY_PAGE, $url) ? null : $url;
    }
}
