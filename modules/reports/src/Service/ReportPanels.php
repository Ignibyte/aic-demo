<?php

declare(strict_types=1);

namespace App\Reports\Service;

use AIC\Component\Domain\GuardFields;
use AIC\Component\Domain\KeyedComponent;
use AIC\Http\Domain\InputValues;
use AIC\Session\Contracts\Session;
use App\Reports\Entity\ReportKinds;
use App\Reports\Form\RangeCheck;
use App\Reports\Form\RangeChecks;
use App\Reports\Form\RangeFilters;
use App\Reports\Repository\RangeRepository;
use App\Staff\Entity\PageOutcome;
use App\Staff\Service\StaffPages;
use LogicException;
use RuntimeException;

/**
 * The reports page (#21): the range asked for, checked, then its panels in the staff page frame. The range
 * comes first, wide (a refused range's warning, the line about the export the query names, the presets and the two
 * dates), then each report's panel over the range, in the page's order; a refused range answers 422.
 */
final readonly class ReportPanels
{
    /**
     * @param RangeRepository $rangeRepository The presets.
     * @param RangeChecks     $rangeChecks     Reads the range.
     * @param ExportDesk      $exportDesk      The export's line.
     * @param ReportCards     $reportCards     Each report's panel.
     * @param StaffPages      $staffPages      The staff pages' regions.
     * @param RangeFilters    $rangeFilters    The presets' links, the dates' form and a refused range's warning.
     * @param ReportKinds     $reportKinds     The reports, in order.
     */
    public function __construct(
        private RangeRepository $rangeRepository,
        private RangeChecks $rangeChecks,
        private ExportDesk $exportDesk,
        private ReportCards $reportCards,
        private StaffPages $staffPages = new StaffPages(),
        private RangeFilters $rangeFilters = new RangeFilters(),
        private ReportKinds $reportKinds = new ReportKinds(),
    ) {
    }

    /**
     * @param InputValues $inputValues The page's values: the range and the export its query names.
     * @param Session     $session     The request's session, a manager's.
     * @param GuardFields $guardFields The export forms' guard fields.
     *
     * @throws RuntimeException When the figures, the presets or the export cannot be read.
     * @throws LogicException   When a key, a region or an entity type is malformed.
     *
     * @return PageOutcome The reports; 422 for a refused range, with this month's.
     */
    public function page(InputValues $inputValues, Session $session, GuardFields $guardFields): PageOutcome
    {
        $rangeCheck = $this->rangeChecks->query($inputValues);
        $status = $rangeCheck->refused()
            ? 422
            : 200;
        $exportLine = $this->exportDesk->status($inputValues, $session);

        return $this->staffPages->page('Reports', $this->panels($rangeCheck, $exportLine, $guardFields), $status);
    }

    /**
     * @param RangeCheck           $rangeCheck  The range asked for, checked.
     * @param list<KeyedComponent> $exportLine  The line about the export the query names; empty for none.
     * @param GuardFields          $guardFields The export forms' guard fields.
     *
     * @throws RuntimeException When the figures or the presets cannot be read.
     * @throws LogicException   When a key or an entity type is malformed.
     *
     * @return list<KeyedComponent> The panels, each keyed.
     */
    private function panels(RangeCheck $rangeCheck, array $exportLine, GuardFields $guardFields): array
    {
        $reportRange = $rangeCheck->reportRange;
        $body = $rangeCheck->refused()
            ? [new KeyedComponent('refused', $this->rangeFilters->refusal())]
            : [];

        foreach ($exportLine as $keyedComponent) {
            $body[] = $keyedComponent;
        }

        $body[] = new KeyedComponent('presets', $this->rangeFilters->presets($this->rangeRepository->presets(), $reportRange));
        $body[] = new KeyedComponent('dates', $this->rangeFilters->filterBar($rangeCheck));
        $panels = [$this->rangeFilters->panel($reportRange, $body)];

        foreach ($this->reportKinds->all() as $reportKind) {
            $panels[] = $this->reportCards->card($reportKind, $reportRange, $guardFields);
        }

        return $panels;
    }
}
