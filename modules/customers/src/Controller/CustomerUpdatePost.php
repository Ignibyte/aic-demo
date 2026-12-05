<?php

declare(strict_types=1);

namespace App\Customers\Controller;

use AIC\Controller\Application\PageDocuments;
use AIC\Controller\Contracts\Page;
use AIC\Controller\Contracts\PageResponse;
use AIC\Controller\Domain\PageRedirect;
use AIC\Database\Contracts\QueryException;
use AIC\Form\Application\FormTokens;
use AIC\Http\Application\RequestInputs;
use AIC\Session\Application\RequestSession;
use App\Customers\Entity\Customer;
use App\Customers\Form\CustomerSaves;
use App\Customers\Service\CustomerRecords;
use LogicException;
use Override;
use Psr\Http\Message\ServerRequestInterface;

/**
 * POST /app/customers/{id}: saves the edit form when its envelope seals this customer's path and every field
 * passes, then goes to the customer (303); else the form again (422), 400 for the envelope, or 404.
 */
final readonly class CustomerUpdatePost implements Page
{
    /**
     * @param RequestInputs   $requestInputs   Reads the request's values.
     * @param FormTokens      $formTokens      Issues the form's guard fields.
     * @param RequestSession  $requestSession  Reads the visitor's session.
     * @param PageDocuments   $pageDocuments   The theme's document around the page.
     * @param CustomerRecords $customerRecords The route's customer, and the 404 page.
     * @param CustomerSaves   $customerSaves   The form's flows.
     */
    public function __construct(
        private RequestInputs $requestInputs,
        private FormTokens $formTokens,
        private RequestSession $requestSession,
        private PageDocuments $pageDocuments,
        private CustomerRecords $customerRecords,
        private CustomerSaves $customerSaves,
    ) {
    }

    /**
     * @param ServerRequestInterface $serverRequest The posted form, with its session.
     *
     * @throws QueryException When the customers cannot be read or written.
     * @throws LogicException When the request has no session, the envelope cannot be sealed, or a key does not fit the theme.
     *
     * @return PageResponse 303 to the customer, 422, 400 or 404.
     */
    #[Override]
    public function page(ServerRequestInterface $serverRequest): PageResponse
    {
        $inputValues = $this->requestInputs->read($serverRequest);
        $customer = $this->customerRecords->find($inputValues);
        $guardFields = $this->formTokens->guard($serverRequest);
        $pageOutcome = $customer instanceof Customer
            ? $this->customerSaves->update($customer, $inputValues, $guardFields, $this->requestSession->read($serverRequest))
            : $this->customerRecords->missing();

        return $pageOutcome->path === ''
            ? $this->pageDocuments->page($pageOutcome->regions, $pageOutcome->status, $pageOutcome->pageTitle())
            : new PageRedirect($pageOutcome->path);
    }
}
