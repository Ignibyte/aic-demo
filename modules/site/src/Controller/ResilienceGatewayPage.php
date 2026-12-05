<?php

declare(strict_types=1);

namespace App\Site\Controller;

use AIC\Controller\Application\PageDocuments;
use AIC\Controller\Contracts\Page;
use AIC\Controller\Contracts\PageResponse;
use AIC\Form\Application\FormTokens;
use App\Site\Service\ResilienceWatches;
use LogicException;
use Override;
use Psr\Http\Message\ServerRequestInterface;

/**
 * GET /theme/resilience/gateway (#34): the style guide's write with no answer. Its form posts to this path, which has
 * no POST route: `ResilienceFaults` answers every POST to it as the gateway in front of the app does after its own
 * timeout, 504 in plain text.
 */
final readonly class ResilienceGatewayPage implements Page
{
    /**
     * @param FormTokens        $formTokens        Issues the forms' guard fields.
     * @param PageDocuments     $pageDocuments     The theme's document around the page.
     * @param ResilienceWatches $resilienceWatches The watched cases.
     */
    public function __construct(
        private FormTokens $formTokens,
        private PageDocuments $pageDocuments,
        private ResilienceWatches $resilienceWatches,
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
        $pageOutcome = $this->resilienceWatches->gateway($this->formTokens->guard($serverRequest));

        return $this->pageDocuments->page($pageOutcome->regions, $pageOutcome->status, $pageOutcome->pageTitle());
    }
}
