<?php

declare(strict_types=1);

namespace App\Customers\Controller;

use AIC\Controller\Application\PageDocuments;
use AIC\Controller\Contracts\Page;
use AIC\Controller\Contracts\PageResponse;
use AIC\Controller\Domain\PageRedirect;
use AIC\Form\Application\FormTokens;
use AIC\Http\Application\RequestInputs;
use AIC\Session\Application\RequestSession;
use App\Customers\Entity\Customer;
use App\Customers\Form\CustomerDeletes;
use App\Customers\Service\CustomerRecords;
use LogicException;
use Override;
use Psr\Http\Message\ServerRequestInterface;
use RuntimeException;

/**
 * POST /app/customers/{id}/delete: deletes the customer when the envelope seals its path, then goes to the list
 * (303); else 400 for the envelope, or 404.
 */
final readonly class CustomerDeletePost implements Page
{
    /**
     * @param RequestInputs   $requestInputs   Reads the request's values.
     * @param FormTokens      $formTokens      Issues the form's guard fields.
     * @param RequestSession  $requestSession  Reads the visitor's session.
     * @param PageDocuments   $pageDocuments   The theme's document around the page.
     * @param CustomerRecords $customerRecords The route's customer, and the 404 page.
     * @param CustomerDeletes $customerDeletes The delete's flows.
     */
    public function __construct(
        private RequestInputs $requestInputs,
        private FormTokens $formTokens,
        private RequestSession $requestSession,
        private PageDocuments $pageDocuments,
        private CustomerRecords $customerRecords,
        private CustomerDeletes $customerDeletes,
    ) {
    }

    /**
     * @param ServerRequestInterface $serverRequest The posted form, with its session.
     *
     * @throws RuntimeException When the customer cannot be read or deleted, or the dealership's name cannot be read.
     * @throws LogicException   When the request has no session, or a key does not fit the theme.
     *
     * @return PageResponse 303 to the list, 400 or 404.
     */
    #[Override]
    public function page(ServerRequestInterface $serverRequest): PageResponse
    {
        $inputValues = $this->requestInputs->read($serverRequest);
        $customer = $this->customerRecords->find($inputValues);
        $session = $this->requestSession->read($serverRequest);
        $pageOutcome = $customer instanceof Customer
            ? $this->customerDeletes->delete($customer, $inputValues, $this->formTokens->guard($serverRequest), $session)
            : $this->customerRecords->missing();

        return $pageOutcome->path === ''
            ? $this->pageDocuments->page($pageOutcome->regions, $pageOutcome->status, $pageOutcome->pageTitle())
            : new PageRedirect($pageOutcome->path);
    }
}
