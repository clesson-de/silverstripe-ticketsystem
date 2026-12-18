<?php

declare(strict_types=1);

namespace Clesson\TicketSystem\Tests\Services;

use SilverStripe\Dev\SapphireTest;
use SilverStripe\View\SSViewer;
use SilverStripe\View\ThemeResourceLoader;

/**
 * The module must not set its own theme: it would replace the framework default on sites
 * without a theme config and take precedence over the templates of a site theme.
 *
 * @package Clesson\TicketSystem
 * @subpackage Tests
 */
class TemplateThemeTest extends SapphireTest
{
    /** The theme list belongs to the website. */
    public function testModuleDoesNotRegisterATheme(): void
    {
        $this->assertNotContains(
            'clesson-de/silverstripe-ticketsystem:',
            (array) SSViewer::config()->uninherited('themes')
        );
    }

    /** Module and framework templates are found through $default. */
    public function testTemplatesAreReachableThroughTheActiveThemes(): void
    {
        $paths = ThemeResourceLoader::inst()->getThemePaths(SSViewer::get_themes());
        foreach ([
            'Clesson/TicketSystem/Email/NotificationHtml.ss',
            'Clesson/TicketSystem/Model/Layout/TicketboardPage.ss',
            'SilverStripe/Forms/Includes/Form.ss',
        ] as $template) {
            $this->assertNotEmpty(
                array_filter($paths, static fn(string $path): bool => is_file(BASE_PATH . '/' . $path . '/templates/' . $template)),
                $template . ' is not reachable.'
            );
        }
    }
}
