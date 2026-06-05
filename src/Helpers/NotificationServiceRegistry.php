<?php

declare(strict_types=1);

namespace Clesson\TicketSystem\Helper;

use Clesson\TicketSystem\Interfaces\NotificationServiceInterface;
use Clesson\TicketSystem\Service\NotificationFacade;
use SilverStripe\Core\ClassInfo;

/**
 * Discovers all classes implementing NotificationServiceInterface.
 *
 * @package Clesson\TicketSystem
 * @subpackage Helper
 */
class NotificationServiceRegistry
{
    /**
     * Returns an associative array of FQCN => label for all registered notification services.
     *
     * @return array<string, string>
     */
    public static function getAvailableServices(): array
    {
        $implementations = ClassInfo::implementorsOf(NotificationServiceInterface::class);
        $options = [];

        foreach ($implementations as $className) {
            if ($className === NotificationFacade::class) {
                continue;
            }

            $label = method_exists($className, 'getLabel')
                ? $className::getLabel()
                : ClassInfo::shortName($className);

            $options[$className] = $label;
        }

        return $options;
    }
}

