<?php

declare(strict_types=1);

namespace App\Reports\Migration;

use AIC\Schema\Contracts\Migration;
use AIC\Schema\Contracts\Schema;
use InvalidArgumentException;
use Override;

/**
 * Drops the reports' eight views (#50): each report is read from the tables through `EntityTotals::report()` and the
 * clock's today, and what no query says is worked out in PHP. `CreateReportViews`, `CreateReportRangeViews` and
 * `CreateReportExportsView` stay, as history a fresh database replays.
 */
final readonly class DropReportViews implements Migration
{
    /**
     * @return string Its version, after every migration that made a view (#50).
     */
    #[Override]
    public function version(): string
    {
        return '2026_11_30_000007_drop_report_views';
    }

    /**
     * @param Schema $schema The schema to describe it on.
     *
     * @throws InvalidArgumentException When a view's name is malformed.
     */
    #[Override]
    public function describe(Schema $schema): void
    {
        $schema->dropView('report_aged_stock');
        $schema->dropView('report_day');
        $schema->dropView('report_calendar');
        $schema->dropView('report_ranges');
        $schema->dropView('report_sales');
        $schema->dropView('report_stock');
        $schema->dropView('report_leads');
        $schema->dropView('report_export_states');
    }
}
