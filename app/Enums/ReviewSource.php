<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Where a review came from.
 *
 * - Customer: submitted on the site by a logged-in customer (has a user_id).
 * - Admin: entered in the admin panel from an off-site source such as a
 *   Facebook page comment; carries only the reviewer's name.
 */
enum ReviewSource: string
{
    case Customer = 'customer';
    case Admin = 'admin';

    public function label(): string
    {
        return match ($this) {
            self::Customer => 'Customer',
            self::Admin => 'Added by admin',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Customer => 'success',
            self::Admin => 'info',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $case) {
            $options[$case->value] = $case->label();
        }

        return $options;
    }
}
