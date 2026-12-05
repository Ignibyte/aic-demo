<?php

declare(strict_types=1);

namespace App\Customers\Controller;

use AIC\Controller\Application\PageDocuments;
use AIC\Controller\Contracts\Page;
use AIC\Controller\Contracts\PageResponse;
use AIC\Database\Contracts\QueryException;
use AIC\Form\Application\FormTokens;
use AIC\Http\Application\RequestInputs;
use App\Customers\Form\CustomerSaves;
use LogicException;
use Override;
use Psr\Http\Message\ServerRequestInterface;

/**
 * GET /app/customers/{id}/edit: the form filled from the customer, its envelope sealing the customer's path; 404
 * for an id no customer has.
 */
final readonly class CustomerEditPage implements Page
{
    /**
     * @param RequestInputs $requestInputs Reads the request's values.
     * @param FormTokens    $formTokens    Issues the form's guard fields.
     * @param PageDocuments $pageDocuments The theme's document around the page.
     * @param CustomerSaves $customerSaves The form's flows.
     */
    public function __construct(
        private RequestInputs $requestInputs,
        private FormTokens $formTokens,
        private PageDocuments $pageDocuments,
        private CustomerSaves $customerSaves,
    ) {
    }

    /**
     * @param ServerRequestInterface $serverRequest The request, from a signed-in member of staff.
     *
     * @throws QueryException When the customer cannot be read.
     * @throws LogicException When the request has no session, the envelope cannot be sealed, or a key does not fit the theme.
     *
     * @return PageResponse The filled form, or 404.
     */
    #[Override]
    public function page(ServerRequestInterface $serverRequest): PageResponse
    {
        $inputValues = $this->requestInputs->read($serverRequest);
        $guardFields = $this->formTokens->guard($serverRequest);
        $pageOutcome = $this->customerSaves->edit($inputValues, $guardFields);

        return $this->pageDocuments->page($pageOutcome->regions, $pageOutcome->status, $pageOutcome->pageTitle());
    }
}
