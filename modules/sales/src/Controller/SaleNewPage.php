<?php

declare(strict_types=1);

namespace App\Sales\Controller;

use AIC\Controller\Application\PageDocuments;
use AIC\Controller\Contracts\Page;
use AIC\Controller\Contracts\PageResponse;
use AIC\Form\Application\FormTokens;
use AIC\Http\Application\RequestInputs;
use App\Sales\Form\SaleSaves;
use Override;
use Psr\Http\Message\ServerRequestInterface;
use Throwable;

/**
 * GET /app/sales/new: the sale form, with the vehicle `?vehicle=` names chosen and its list price filled in when it is
 * on the lot and not sold. The prefix is protected, so only signed-in staff reach it.
 */
final readonly class SaleNewPage implements Page
{
    /**
     * @param RequestInputs $requestInputs Reads the request's values.
     * @param FormTokens    $formTokens    Issues the form's guard fields.
     * @param PageDocuments $pageDocuments The theme's document around the page.
     * @param SaleSaves     $saleSaves     The form's flows.
     */
    public function __construct(
        private RequestInputs $requestInputs,
        private FormTokens $formTokens,
        private PageDocuments $pageDocuments,
        private SaleSaves $saleSaves,
    ) {
    }

    /**
     * @param ServerRequestInterface $serverRequest The request, from a signed-in member of staff.
     *
     * @throws Throwable When the vehicle, the day or the options cannot be read, the request has no session, or a key
     *                   does not fit the theme.
     *
     * @return PageResponse The form.
     */
    #[Override]
    public function page(ServerRequestInterface $serverRequest): PageResponse
    {
        $inputValues = $this->requestInputs->read($serverRequest);
        $pageOutcome = $this->saleSaves->start($inputValues, $this->formTokens->guard($serverRequest));

        return $this->pageDocuments->page($pageOutcome->regions, $pageOutcome->status, $pageOutcome->pageTitle());
    }
}
