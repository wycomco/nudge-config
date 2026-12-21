<?php

namespace App\Enums;

/**
 * Where a macOS version or hardware model row got its data from.
 * The SOFA sync updates `seeder` and `sofa` rows, but never `manual` ones.
 */
enum DataSource: string
{
    case Seeder = 'seeder';
    case Sofa = 'sofa';
    case Manual = 'manual';

    public function label(): string
    {
        return match ($this) {
            self::Seeder => 'Seeder',
            self::Sofa => 'SOFA',
            self::Manual => 'Manual',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Seeder => 'gray',
            self::Sofa => 'info',
            self::Manual => 'warning',
        };
    }
}
