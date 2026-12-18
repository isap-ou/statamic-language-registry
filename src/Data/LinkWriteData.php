<?php

namespace Isapp\LanguageRegistry\Data;

use Spatie\LaravelData\Data;
use Statamic\Contracts\Entries\Entry;

/**
 * One `translation` field that a save of another entry rewrites: the entry and the IDs
 * its field holds after the save. No IDs: the field goes.
 *
 * @see docs/specs/language-registry.md (FR-3)
 */
class LinkWriteData extends Data
{
    /**
     * @param  list<string>  $ids
     */
    public function __construct(
        public Entry $entry,
        public array $ids,
    ) {}

    /**
     * The value to store: null for no IDs, one ID as a string, more as a list.
     *
     * @return string|list<string>|null
     */
    public function value(): string|array|null
    {
        return match (count($this->ids)) {
            0 => null,
            1 => $this->ids[0],
            default => $this->ids,
        };
    }
}
