<?php

namespace App\Enums;

enum SupportThreadStatus: string
{
    /** Waiting for support: new, or the user wrote after the last reply. */
    case Open = 'open';
    /** Support replied last. */
    case Answered = 'answered';
    /** Closed by support. The user starts a new conversation instead of writing here. */
    case Closed = 'closed';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'Waiting for support',
            self::Answered => 'Answered',
            self::Closed => 'Closed',
        };
    }

    /**
     * Label for the staff section, where "open" means a reply is owed.
     */
    public function staffLabel(): string
    {
        return $this === self::Open ? 'Awaiting reply' : $this->label();
    }

    /**
     * @return array<string, string>
     */
    public static function labels(): array
    {
        $labels = [];

        foreach (self::cases() as $status) {
            $labels[$status->value] = $status->label();
        }

        return $labels;
    }
}
