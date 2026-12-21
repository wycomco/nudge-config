<?php

namespace App\Services\Sofa;

final class SofaSyncResult
{
    /** @var list<string> what was (or, in a dry run, would be) created or changed */
    public array $changes = [];

    /** @var list<string> where SOFA differs from a manually maintained entry */
    public array $differences = [];

    /** @var list<string> feed entries that were skipped */
    public array $warnings = [];

    /** @var list<string> names of major versions that were added inactive and wait for approval */
    public array $newMajors = [];

    public function __construct(
        public readonly bool $dryRun = false,
        public readonly bool $feedUnchanged = false,
    ) {}

    public function hasChanges(): bool
    {
        return $this->changes !== [];
    }

    public function summary(): string
    {
        if ($this->feedUnchanged) {
            return 'The SOFA feed has not changed since the last sync.';
        }

        $parts = [count($this->changes).' '.($this->dryRun ? 'changes would be made' : 'changes')];

        if ($this->newMajors !== []) {
            $parts[] = 'new major versions waiting for approval: '.implode(', ', $this->newMajors);
        }

        if ($this->differences !== []) {
            $parts[] = count($this->differences).' manual entries differ from SOFA';
        }

        if ($this->warnings !== []) {
            $parts[] = count($this->warnings).' feed entries skipped';
        }

        return ucfirst(implode('; ', $parts)).'.';
    }
}
