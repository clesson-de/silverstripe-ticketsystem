<?php

declare(strict_types=1);

namespace Clesson\TicketSystem\Tests\Services;

use Clesson\TicketSystem\Controller\TicketboardApiController;
use Clesson\TicketSystem\Helper\TicketboardLabels;
use PHPUnit\Framework\Attributes\DataProvider;
use SilverStripe\Control\Director;
use SilverStripe\Dev\SapphireTest;
use SilverStripe\i18n\i18n;
use SilverStripe\Model\ArrayData;
use SilverStripe\View\SSViewer;

/**
 * Ensures that the ticketboard and the notification emails are fully translated.
 *
 * @package Clesson\TicketSystem
 * @subpackage Tests
 */
class TicketboardLabelsTest extends SapphireTest
{
    protected $usesDatabase = true;

    /** The script knows exactly the keys PHP delivers, with the same English texts. */
    public function testScriptFallbacksMatchTheLabels(): void
    {
        i18n::set_locale('en_US');
        $source = (string) file_get_contents(self::moduleDir() . '/client/ticketboard/src/labels.ts');
        preg_match_all("/^    ([A-Z_]+): '(.*)',$/m", $source, $matches);

        $this->assertSame(TicketboardLabels::all(), array_combine($matches[1], $matches[2]));
    }

    /** The compiled script is up to date and no label is superfluous. */
    public function testEveryLabelIsUsedByTheCompiledScript(): void
    {
        $script = (string) file_get_contents(self::moduleDir() . '/client/ticketboard/dist/ticketboard.js');
        foreach (array_keys(TicketboardLabels::all()) as $key) {
            $this->assertMatchesRegularExpression("/(t\\(|label: )'" . $key . "'/", $script, $key . ' is not used.');
        }
    }

    /**
     * @return array<string, array{string}>
     */
    public static function boardTemplates(): array
    {
        return [
            'page' => ['Clesson\\TicketSystem\\Model\\Layout\\TicketboardPage'],
            'element' => ['Clesson\\TicketSystem\\Element\\ElementTicketboard'],
        ];
    }

    /** The JSON survives the escaping in the HTML attribute. */
    #[DataProvider('boardTemplates')]
    public function testTemplatePassesLabelsAndLocale(string $template): void
    {
        i18n::set_locale('fr_FR');
        $labels = TicketboardLabels::all();
        $html = (string) SSViewer::create($template)->process(ArrayData::create([
            'TicketboardLabels' => TicketboardLabels::toJson(),
            'TicketboardLocale' => i18n::get_locale(),
        ]));

        $this->assertSame('Fermer', $labels['CLOSE']);
        $this->assertStringContainsString('data-locale="fr_FR"', $html);
        $this->assertSame(1, preg_match('/data-labels="([^"]*)"/', $html, $match));
        $this->assertSame($labels, json_decode(html_entity_decode($match[1], ENT_QUOTES), true));
    }

    /** The API answers in the language of the page and ignores malformed locales. */
    public function testApiUsesTheLocaleOfThePage(): void
    {
        i18n::set_locale('en_US');
        foreach (['de_DE' => 'Sie sind nicht angemeldet.', '../x' => 'Not logged in.'] as $locale => $expected) {
            $this->logOut();
            i18n::set_locale('en_US');
            $response = Director::test(
                'ticketboard-api/projects',
                [],
                null,
                'GET',
                null,
                [TicketboardApiController::LOCALE_HEADER => $locale]
            );

            $this->assertSame(403, $response->getStatusCode());
            $this->assertSame($expected, json_decode((string) $response->getBody(), true)['message']);
        }
    }

    /** Warning emails carry a translated heading in both formats. */
    public function testWarningEmailIsTranslated(): void
    {
        i18n::set_locale('de_DE');
        foreach (['NotificationHtml' => 'Warnung', 'NotificationText' => 'WARNUNG'] as $template => $expected) {
            $viewer = SSViewer::create('Clesson\\TicketSystem\\Email\\' . $template);

            $this->assertStringContainsString($expected, (string) $viewer->process(ArrayData::create(['Type' => 'warning'])));
            $this->assertStringNotContainsString($expected, (string) $viewer->process(ArrayData::create(['Type' => 'info'])));
        }
    }

    private static function moduleDir(): string
    {
        return dirname(__DIR__, 2);
    }
}
