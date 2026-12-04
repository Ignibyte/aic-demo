<?php

declare(strict_types=1);

namespace App\Leads\Service;

use AIC\Component\Domain\GuardFields;
use AIC\Component\Domain\KeyedComponent;
use AIC\Session\Contracts\Session;
use App\Leads\Form\BoardColumns;
use App\Leads\Repository\LeadRepository;
use App\Staff\Entity\PageOutcome;
use App\Staff\Service\StaffNotices;
use App\Staff\Service\StaffPages;
use App\Theme\Components\LeadBoard\LeadBoard as BoardGrid;
use App\Theme\Components\Notice\Notice;
use App\Theme\Components\Notice\NoticeTone;
use App\Theme\Components\Panel\Panel;
use LogicException;
use UnexpectedValueException;

/**
 * The leads board's page (#30): the staff page `Leads` with the list's panel key, holding a move's notice, the tabs
 * between the list and the board, and the board, its five columns each keyed by its stage, anchored, and built from a
 * source (`BoardColumns`), so a Tessera answer that names two columns reads those two alone. A move's answer is this
 * page, built with the lead that moved, whose card takes focus in its new column. It answers the page as a
 * `PageOutcome`, which the controller puts in the theme's document.
 */
final readonly class LeadBoard
{
    /**
     * The board's stream, which the board opens while it is on the page.
     */
    public const string STREAM = '/app/leads/events';

    /**
     * The board's anchor.
     */
    public const string ANCHOR = 'leads-board';

    /**
     * @param LeadRepository $leadRepository The leads the columns read.
     * @param StaffPages     $staffPages     The staff pages' regions.
     * @param BoardColumns   $boardColumns   The board's columns.
     * @param StaffNotices   $staffNotices   A move's notice.
     * @param LeadQueries    $leadQueries    The tabs between the list and the board.
     */
    public function __construct(
        private LeadRepository $leadRepository,
        private StaffPages $staffPages = new StaffPages(),
        private BoardColumns $boardColumns = new BoardColumns(),
        private StaffNotices $staffNotices = new StaffNotices(),
        private LeadQueries $leadQueries = new LeadQueries(),
    ) {
    }

    /**
     * @param Session     $session     The viewer's session, from a signed-in member of staff.
     * @param GuardFields $guardFields Their form token and honeypot, which the cards' forms carry.
     * @param int         $moved       The lead that just moved, whose card takes focus; 0 for none.
     * @param string      $refusal     Why a move was refused; empty when none was.
     * @param int         $status      200, or 422 after a refused move.
     *
     * @throws LogicException           When a key, an anchor or the status does not fit.
     * @throws UnexpectedValueException When the kept role is no role.
     *
     * @return PageOutcome The board.
     */
    public function page(
        Session $session,
        GuardFields $guardFields,
        int $moved,
        string $refusal,
        int $status,
    ): PageOutcome {
        $body = [];

        foreach ($this->staffNotices->take($session, 'leads-notice') as $key => $notice) {
            $body[] = new KeyedComponent($key, $notice);
        }

        if ($refusal !== '') {
            $body[] = new KeyedComponent('refusal', new Notice($refusal, NoticeTone::Warning, 'leads-refusal'));
        }

        $columns = $this->boardColumns->columns($this->leadRepository, $session, $guardFields, $moved);
        $leadBoard = new BoardGrid(self::STREAM, $columns);
        $body[] = new KeyedComponent('views', $this->leadQueries->views(true));
        $body[] = new KeyedComponent('board', $leadBoard, '', self::ANCHOR);
        $description = 'Every lead by where it stands; move a card to change its stage';
        $panel = new Panel('leads', 'Leads board', $description, true, $body);

        return $this->staffPages->page('Leads', [new KeyedComponent('leads', $panel)], $status);
    }
}
