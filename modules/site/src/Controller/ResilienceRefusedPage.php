<?php

declare(strict_types=1);

namespace App\Site\Controller;

use AIC\Controller\Application\PageDocuments;
use AIC\Controller\Contracts\Page;
use AIC\Controller\Contracts\PageResponse;
use AIC\Form\Application\FormTokens;
use App\Site\Form\ThemeEntry;
use App\Site\Service\ResilienceSamples;
use LogicException;
use Override;
use Psr\Http\Message\ServerRequestInterface;

/**
 * GET /theme/resilience/refused (#34): the style guide's refused form case, the guide's vehicle form posting here.
 */
final readonly class ResilienceRefusedPage implements Page
{
    /**
     * @param FormTokens        $formTokens        Issues the forms' guard fields.
     * @param PageDocuments     $pageDocuments     The theme's document around the page.
     * @param ResilienceSamples $resilienceSamples The unwatched cases.
     */
    public function __construct(
        private FormTokens $formTokens,
        private PageDocuments $pageDocuments,
        private ResilienceSamples $resilienceSamples,
    ) {
    }

    /**
     * @param ServerRequestInterface $serverRequest The request, with its session.
     *
     * @throws LogicException When a key is malformed, the page's regions do not fit the theme, or the request carries
     *                        no session.
     *
     * @return PageResponse The case page.
     */
    #[Override]
    public function page(ServerRequestInterface $serverRequest): PageResponse
    {
        $pageOutcome = $this->resilienceSamples->refused($this->formTokens->guard($serverRequest), new ThemeEntry('', '', '', ''), []);

        return $this->pageDocuments->page($pageOutcome->regions, $pageOutcome->status, $pageOutcome->pageTitle());
    }
}
