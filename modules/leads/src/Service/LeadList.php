<?php

declare(strict_types=1);

namespace App\Leads\Service;

use AIC\Component\Domain\KeyedComponent;
use AIC\Database\Contracts\QueryException;
use AIC\Http\Domain\InputValues;
use AIC\Session\Contracts\Session;
use App\Leads\Form\LeadFilters;
use App\Leads\Repository\LeadRepository;
use App\Leads\Repository\SellerRepository;
use App\Staff\Entity\PageOutcome;
use App\Staff\Service\StaffNotices;
use App\Staff\Service\StaffPages;
use App\Theme\Components\Panel\Panel;
use LogicException;

/**
 * The open leads, newest first (#18): the tabs to the board (#30), a filter bar for the kind and the salesperson, a
 * plain GET form that answers the content region in place, and the table of the newest 50 the filter keeps, with how
 * many it keeps in all.
 */
final readonly class LeadList
{
    /**
     * The most leads the table shows.
     */
    private const int SHOWN = 50;

    /**
     * @param LeadRepository   $leadRepository   The leads.
     * @param SellerRepository $sellerRepository The salespeople the filter offers.
     * @param LeadQueries      $leadQueries      Reads the filter.
     * @param LeadFilters      $leadFilters      The filter bar.
     * @param OpenLeads        $openLeads        The table.
     * @param StaffNotices     $staffNotices     A close's notice.
     * @param StaffPages       $staffPages       The staff pages' regions.
     */
    public function __construct(
        private LeadRepository $leadRepository,
        private SellerRepository $sellerRepository,
        private LeadQueries $leadQueries = new LeadQueries(),
        private LeadFilters $leadFilters = new LeadFilters(),
        private OpenLeads $openLeads = new OpenLeads(),
        private StaffNotices $staffNotices = new StaffNotices(),
        private StaffPages $staffPages = new StaffPages(),
    ) {
    }

    /**
     * @param InputValues $inputValues The list's request, as values.
     * @param Session     $session     Its session, which holds a close's notice.
     *
     * @throws QueryException When the leads cannot be read.
     * @throws LogicException When a key, a type or the status is malformed.
     *
     * @return PageOutcome The staff page `Leads`, the list's panel its one panel.
     */
    public function page(InputValues $inputValues, Session $session): PageOutcome
    {
        $panel = $this->panel($inputValues, $session);

        return $this->staffPages->page('Leads', [new KeyedComponent('leads', $panel)], 200);
    }

    /**
     * @param InputValues $inputValues The list's request, as values.
     * @param Session     $session     Its session, which holds a close's notice.
     *
     * @throws QueryException When the leads cannot be read.
     * @throws LogicException When a key or a type is malformed.
     *
     * @return Panel The list's panel, the tabs to the board above it with the list's current.
     */
    private function panel(InputValues $inputValues, Session $session): Panel
    {
        $sellers = $this->sellerRepository->all();
        $leadQuery = $this->leadQueries->read($inputValues, $sellers);
        $count = $this->leadRepository->countOpen($leadQuery->kind, $leadQuery->seller);
        $leads = $this->leadRepository->open($leadQuery->kind, $leadQuery->seller, self::SHOWN);
        $body = [];

        foreach ($this->staffNotices->take($session, 'leads-notice') as $key => $notice) {
            $body[] = new KeyedComponent($key, $notice);
        }

        $body[] = new KeyedComponent('views', $this->leadQueries->views(false));
        $body[] = new KeyedComponent('filters', $this->leadFilters->filterBar($leadQuery, $sellers));
        $body[] = new KeyedComponent('table', $this->openLeads->table($leads, $count));
        $description = 'Questions and test drive requests from the public car pages, newest first';

        return new Panel('leads', 'Open leads', $description, true, $body);
    }
}
