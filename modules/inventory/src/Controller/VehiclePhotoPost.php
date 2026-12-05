<?php

declare(strict_types=1);

namespace App\Inventory\Controller;

use AIC\Controller\Application\PageDocuments;
use AIC\Controller\Contracts\Page;
use AIC\Controller\Contracts\PageResponse;
use AIC\Controller\Domain\PageRedirect;
use AIC\Form\Application\FormTokens;
use AIC\Http\Application\RequestInputs;
use AIC\Session\Application\RequestSession;
use AIC\Tessera\Domain\TesseraRequest;
use App\Inventory\Form\VehiclePhotoForms;
use App\Photos\Service\VehiclePhotos;
use LogicException;
use Override;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\UploadedFileInterface;
use RuntimeException;

use function array_key_exists;

/**
 * POST /app/inventory/{vin}/photos: adds the posted photo when a sales manager or an admin sent it and AIC's
 * `UploadCheck` accepts its content, then goes back to the vehicle (303); else the vehicle's page with the reason
 * (422), 403 for a salesperson, or 404.
 */
final readonly class VehiclePhotoPost implements Page
{
    /**
     * @param RequestInputs     $requestInputs     Reads the request's values.
     * @param FormTokens        $formTokens        Issues the guard fields of the page a refusal shows.
     * @param RequestSession    $requestSession    Reads the visitor's session.
     * @param PageDocuments     $pageDocuments     The theme's document around the page.
     * @param VehiclePhotoForms $vehiclePhotoForms The photos' flows.
     */
    public function __construct(
        private RequestInputs $requestInputs,
        private FormTokens $formTokens,
        private RequestSession $requestSession,
        private PageDocuments $pageDocuments,
        private VehiclePhotoForms $vehiclePhotoForms,
    ) {
    }

    /**
     * @param ServerRequestInterface $serverRequest The posted multipart form, with its session.
     *
     * @throws LogicException   When the request has no session, or a key does not fit the theme.
     * @throws RuntimeException When the vehicle or its photos cannot be read or written, a stored status or the
     *                          member's role is not one, the upload cannot be read or moved, or the bundle's job
     *                          cannot be queued.
     *
     * @return PageResponse 303 to the vehicle, 422, 403 or 404.
     */
    #[Override]
    public function page(ServerRequestInterface $serverRequest): PageResponse
    {
        $uploadedFiles = $serverRequest->getUploadedFiles();
        $photo = array_key_exists(VehiclePhotos::FIELD, $uploadedFiles)
            && $uploadedFiles[VehiclePhotos::FIELD] instanceof UploadedFileInterface
            ? $uploadedFiles[VehiclePhotos::FIELD]
            : null;
        $pageOutcome = $this->vehiclePhotoForms->add(
            $this->requestInputs->read($serverRequest),
            $this->requestSession->read($serverRequest),
            $this->formTokens->guard($serverRequest),
            $serverRequest->getHeaderLine(TesseraRequest::REQUEST) === 'visit',
            $photo,
        );

        return $pageOutcome->path === ''
            ? $this->pageDocuments->page($pageOutcome->regions, $pageOutcome->status, $pageOutcome->pageTitle())
            : new PageRedirect($pageOutcome->path);
    }
}
