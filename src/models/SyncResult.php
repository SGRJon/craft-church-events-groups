<?php

namespace upskillpros\churchsync\models;

/**
 * Counts from one sync of one kind (events or groups).
 */
final class SyncResult
{
    public int $created = 0;
    public int $updated = 0;
    public int $unchanged = 0;
    public int $disabled = 0;

    /** @var string[] */
    public array $errors = [];

    public function __construct(public readonly string $label)
    {
    }

    public function summary(): string
    {
        $text = sprintf(
            '%s: %d new, %d updated, %d unchanged, %d disabled.',
            ucfirst($this->label),
            $this->created,
            $this->updated,
            $this->unchanged,
            $this->disabled,
        );
        if ($this->errors) {
            $text .= ' ' . count($this->errors) . ' could not be saved: ' . implode(' ', $this->errors);
        }
        return $text;
    }
}
