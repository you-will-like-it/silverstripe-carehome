<?php

declare(strict_types=1);

namespace YouWillLikeIT\CareHome\Control\Portal;

use YouWillLikeIT\CareHome\Control\Portal\Admin\AdminPortalController;
use YouWillLikeIT\CareHome\Security\CareHomePermissions;

/**
 * Where a PIN login lands, per permission area.
 */
final class AreaLinks
{
    public static function forCode(?string $code): string
    {
        return match ($code) {
            CareHomePermissions::KITCHEN => KitchenController::singleton()->Link(),
            CareHomePermissions::ADMIN, CareHomePermissions::REPORTS, CareHomePermissions::AUDIT
                => AdminPortalController::singleton()->Link(),
            default => PortalController::singleton()->Link(),
        };
    }

    /**
     * PIN areas with $first tried first.
     *
     * @return list<string>
     */
    public static function codesStartingWith(string $first): array
    {
        return array_values(array_unique([$first, ...CareHomePermissions::PIN_AREAS]));
    }
}
