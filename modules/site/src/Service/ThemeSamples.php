<?php

declare(strict_types=1);

namespace App\Site\Service;

use AIC\Component\Contracts\Component;
use AIC\Component\Domain\GuardFields;
use AIC\Component\Domain\KeyedComponent;
use AIC\Http\Domain\InputValues;
use App\Site\Form\ThemeEntry;
use App\Theme\Components\Panel\Panel;
use App\Theme\Components\PanelGrid\PanelGrid;
use LogicException;

/**
 * The style guide's content: a line saying what it is, then every part of Lotline's theme with sample data in a
 * dashboard grid, from the figures and charts down to the forms, the notices, the account menu and the icons, and the
 * links to the resilience cases (#34) and the Coverage page (#38).
 */
final readonly class ThemeSamples
{
    /**
     * @param ResilienceCases    $resilienceCases    The resilience cases' links (#34).
     * @param ThemeSampleCharts  $themeSampleCharts  The figures and charts.
     * @param ThemeSampleRecords $themeSampleRecords The list.
     * @param ThemeSampleForms   $themeSampleForms   The vehicle form.
     * @param ThemeSampleActions $themeSampleActions The delete and sign-out forms.
     * @param ThemeSampleParts   $themeSampleParts   The card, badges, notices and icons.
     * @param CoverageCatalog    $coverageCatalog    The Coverage page's link (#38).
     */
    public function __construct(
        private ResilienceCases $resilienceCases,
        private ThemeSampleCharts $themeSampleCharts = new ThemeSampleCharts(),
        private ThemeSampleRecords $themeSampleRecords = new ThemeSampleRecords(),
        private ThemeSampleForms $themeSampleForms = new ThemeSampleForms(),
        private ThemeSampleActions $themeSampleActions = new ThemeSampleActions(),
        private ThemeSampleParts $themeSampleParts = new ThemeSampleParts(),
        private CoverageCatalog $coverageCatalog = new CoverageCatalog(),
    ) {
    }

    /**
     * @param InputValues           $inputValues The request, as values: the list's query.
     * @param GuardFields           $guardFields The visitor's CSRF token and honeypot, for the sample forms.
     * @param ThemeEntry            $themeEntry  The vehicle form's values; empty on a first visit.
     * @param array<string, string> $problems    What is wrong with them, by field name.
     *
     * @throws LogicException When a key is malformed.
     *
     * @return list<Component> The `content` region's components.
     */
    public function content(
        InputValues $inputValues,
        GuardFields $guardFields,
        ThemeEntry $themeEntry,
        array $problems,
    ): array {
        return [
            $this->themeSampleParts->intro(),
            new PanelGrid([
                ...$this->themeSampleCharts->items(),
                ...$this->panels($inputValues, $guardFields, $themeEntry, $problems),
            ]),
        ];
    }

    /**
     * @param InputValues           $inputValues The request, as values: the list's query.
     * @param GuardFields           $guardFields The visitor's CSRF token and honeypot.
     * @param ThemeEntry            $themeEntry  The vehicle form's values.
     * @param array<string, string> $problems    What is wrong with them, by field name.
     *
     * @throws LogicException When a key is malformed.
     *
     * @return list<KeyedComponent> The list, record, delete and form panels, then the smaller parts'.
     */
    private function panels(
        InputValues $inputValues,
        GuardFields $guardFields,
        ThemeEntry $themeEntry,
        array $problems,
    ): array {
        $vehicleForm = $this->themeSampleForms->vehicle($guardFields, $themeEntry, $problems, '/theme');

        return [
            $this->panel('inventory', 'Inventory', 'A list: filters, sortable heads, badges and pages', true, [
                ...$this->themeSampleRecords->list($inputValues),
            ]),
            $this->panel('vehicle', 'A record', 'Its facts, its status and what can be done', false, [
                new KeyedComponent('card', $this->themeSampleParts->record()),
            ]),
            $this->panel('confirm', 'Before deleting', 'A question with its form and a way back', false, [
                new KeyedComponent('card', $this->themeSampleActions->confirm($guardFields)),
            ]),
            $this->panel('form', 'A form', 'Fields in a grid, posted for real: leave it empty for the errors', true, [
                new KeyedComponent('vehicle', $vehicleForm),
            ]),
            ...$this->small($guardFields),
        ];
    }

    /**
     * @param GuardFields $guardFields The visitor's CSRF token and honeypot, for the sign-out form.
     *
     * @throws LogicException When a key is malformed.
     *
     * @return list<KeyedComponent> The badge, notice, account and icon panels, then the guides' links.
     */
    private function small(GuardFields $guardFields): array
    {
        $keyedComponent = new KeyedComponent('legend', $this->themeSampleParts->icons());

        return [
            $this->panel('badges', 'Badges', "A record's status", false, $this->themeSampleParts->badges()),
            $this->panel('notices', 'Notices', 'Short messages', false, $this->themeSampleParts->notices()),
            $this->panel('account', 'Account menu', 'A sample staff member; nobody is signed in', false, [
                new KeyedComponent('menu', $this->themeSampleActions->account($guardFields)),
            ]),
            $this->panel('icons', 'Icons', 'Heroicons, 20 solid', false, [$keyedComponent]),
            ...$this->guides(),
        ];
    }

    /**
     * @throws LogicException When a key is malformed.
     *
     * @return list<KeyedComponent> The panels that link to the guide's other pages: the resilience cases (#34) and the
     *                              Coverage page (#38).
     */
    private function guides(): array
    {
        return [
            $this->panel(
                'resilience',
                'Resilience',
                'What Tessera does when something goes wrong, one case a page',
                false,
                $this->resilienceCases->links(),
            ),
            $this->panel(
                'coverage',
                'Coverage',
                'Every AIC and Tessera surface: where Lotline uses it, or why not',
                false,
                $this->coverageCatalog->links(),
            ),
        ];
    }

    /**
     * @param string               $id          The panel's id stem, also its key.
     * @param string               $title       Its heading.
     * @param string               $description The line under it.
     * @param bool                 $wide        Whether it spans the grid.
     * @param list<KeyedComponent> $body        What it shows.
     *
     * @throws LogicException When the key is malformed.
     *
     * @return KeyedComponent The panel, keyed by its id.
     */
    private function panel(string $id, string $title, string $description, bool $wide, array $body): KeyedComponent
    {
        return new KeyedComponent($id, new Panel($id, $title, $description, $wide, $body));
    }
}
