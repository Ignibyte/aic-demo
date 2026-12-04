<?php

declare(strict_types=1);

namespace App\Reports\Service;

use AIC\Component\Domain\KeyedComponent;
use AIC\Http\Domain\InputValues;
use AIC\Session\Contracts\Session;
use AIC\Storage\Application\PrivateFiles;
use App\Reports\Entity\ReportExport;
use App\Reports\Repository\ExportRepository;
use App\Theme\Components\DownloadLink\DownloadLink;
use App\Theme\Components\Notice\Notice;
use App\Theme\Components\Notice\NoticeTone;
use LogicException;
use RuntimeException;

use function ctype_digit;
use function strlen;

/**
 * A CSV export once it is asked for (#21): the reports page's line about the export its query names, preparing or
 * ready to download; and the export its download route names, which only its member gets, ready, within its seven days
 * and with its file kept. `ReportExportStream` answers every other case 404, so another member cannot tell that an
 * export is there.
 */
final readonly class ExportDesk
{
    /**
     * The download's media type.
     */
    public const string CSV = 'text/csv; charset=utf-8';

    /**
     * The line's id.
     */
    private const string STATUS = 'report-export-status';

    /**
     * @param ExportRepository $exportRepository The exports.
     * @param ReportAccess     $reportAccess     Whose exports they are.
     * @param PrivateFiles     $privateFiles     AIC's private files, where the exports are kept.
     */
    public function __construct(
        private ExportRepository $exportRepository,
        private ReportAccess $reportAccess,
        private PrivateFiles $privateFiles,
    ) {
    }

    /**
     * @param InputValues $inputValues The reports page's values: `export` in its query names one.
     * @param Session     $session     The request's session, whose member the export must be.
     *
     * @throws RuntimeException When the export cannot be read.
     * @throws LogicException   When an entity type or a key is malformed.
     *
     * @return list<KeyedComponent> The export's line, preparing or ready with its download link; none when the query
     *                              names no export of the member's within its seven days.
     */
    public function status(InputValues $inputValues, Session $session): array
    {
        $reportExport = $this->own($inputValues->query('export'), $session);

        if (!$reportExport instanceof ReportExport) {
            return [];
        }

        $what = 'The ' . $reportExport->reportKind->title() . ' CSV for ' . $reportExport->reportRange->from . ' to '
            . $reportExport->reportRange->until;

        if (!$reportExport->ready) {
            $message = $what . ' is being prepared. You will be notified when it is ready.';

            return [new KeyedComponent('export', new Notice($message, NoticeTone::Info, self::STATUS))];
        }

        return [
            new KeyedComponent('export', new Notice($what . ' is ready.', NoticeTone::Success, self::STATUS)),
            new KeyedComponent('download', new DownloadLink('report-export-download', 'Download the CSV', $reportExport->path())),
        ];
    }

    /**
     * @param string  $id      The download route's id, as the request gave it.
     * @param Session $session The request's session, whose member the export must be.
     *
     * @throws LogicException   When an entity type or a key is malformed.
     * @throws RuntimeException When the export cannot be read.
     *
     * @return ReportExport|null The member's ready export within its seven days, its file kept, to send as `CSV` under
     *                           its report's and range's name; null for any other.
     */
    public function download(string $id, Session $session): ?ReportExport
    {
        $reportExport = $this->own($id, $session);

        return $reportExport instanceof ReportExport && $reportExport->ready && $this->privateFiles->exists($reportExport->key())
            ? $reportExport
            : null;
    }

    /**
     * @param string  $id      An export's id as a request gave it.
     * @param Session $session The session of who asks for it.
     *
     * @throws RuntimeException When the export cannot be read.
     * @throws LogicException   When an entity type is malformed.
     *
     * @return ReportExport|null The export when the id is one and it is the signed-in member's within its seven days;
     *                           else null.
     */
    private function own(string $id, Session $session): ?ReportExport
    {
        $userId = $this->reportAccess->userId($session);

        return $id === '' || strlen($id) > 18 || !ctype_digit($id) || $userId === 0
            ? null
            : $this->exportRepository->own((int) $id, $userId);
    }
}
