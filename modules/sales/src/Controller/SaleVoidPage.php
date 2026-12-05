<?php

declare(strict_types=1);

namespace App\Sales\Controller;

use AIC\Controller\Application\PageDocuments;
use AIC\Controller\Contracts\Page;
use AIC\Controller\Contracts\PageResponse;
use AIC\Database\Contracts\QueryException;
use AIC\Form\Application\FormTokens;
use AIC\Http\Application\RequestInputs;
use App\Sales\Form\SaleVoids;
use LogicException;
use Override;
use Psr\Http\Message\ServerRequestInterface;

/**
 * GET /app/sales/{id}/void: asks before a sale is voided; 404 for an id no sale has.
 */
final readonly class SaleVoidPage implements Page
{
    /**
     * @param RequestInputs $requestInputs Reads the request's values.
     * @param FormTokens    $formTokens    Issues the form's guard fields.
     * @param PageDocuments $pageDocuments The theme's document around the page.
     * @param SaleVoids     $saleVoids     The void's flows.
     */
    public function __construct(
        private RequestInputs $requestInputs,
        private FormTokens $formTokens,
        private PageDocuments $pageDocuments,
        private SaleVoids $saleVoids,
    ) {
    }

    /**
     * @param ServerRequestInterface $serverRequest The request, from a signed-in member of staff.
     *
     * @throws QueryException When the sale cannot be read.
     * @throws LogicException When the request has no session, the envelope cannot be sealed, or a key does not fit the theme.
     *
     * @return PageResponse The page that asks first, or 404.
     */
    #[Override]
    public function page(ServerRequestInterface $serverRequest): PageResponse
    {
        $inputValues = $this->requestInputs->read($serverRequest);
        $pageOutcome = $this->saleVoids->confirm($inputValues, $this->formTokens->guard($serverRequest));

        return $this->pageDocuments->page($pageOutcome->regions, $pageOutcome->status, $pageOutcome->pageTitle());
    }
}
