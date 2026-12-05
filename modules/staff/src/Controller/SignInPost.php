<?php

declare(strict_types=1);

namespace App\Staff\Controller;

use AIC\Auth\Application\Authenticator;
use AIC\Controller\Application\PageDocuments;
use AIC\Controller\Contracts\Page;
use AIC\Controller\Contracts\PageResponse;
use AIC\Controller\Domain\PageFullVisit;
use AIC\Form\Application\FormTokens;
use AIC\Form\Domain\SameOriginPath;
use AIC\Http\Application\RequestInputs;
use AIC\Session\Application\RequestSession;
use App\Staff\Form\SignInForm;
use App\Staff\Repository\StaffRepository;
use App\Staff\Service\StaffDealership;
use App\Staff\Service\StaffSession;
use LogicException;
use Override;
use Psr\Http\Message\ServerRequestInterface;
use RuntimeException;

/**
 * POST /sign-in: signs the member of staff in and goes to `next` when it is a path on this site, else to /app, as a
 * full visit so the header loads again; a wrong email or password shows the form again (422), never saying which.
 */
final readonly class SignInPost implements Page
{
    /**
     * What a refused sign-in says.
     */
    private const string REFUSED = 'Wrong email or password.';

    /**
     * @param RequestInputs   $requestInputs   Reads the posted fields.
     * @param RequestSession  $requestSession  Reads the visitor's session.
     * @param PageDocuments   $pageDocuments   The theme's document around the form shown again.
     * @param StaffDealership $staffDealership The dealership's name, for the panel's line.
     * @param FormTokens      $formTokens      Issues the visitor's guard fields.
     * @param Authenticator   $authenticator   Signs the member in.
     * @param StaffRepository $staffRepository Reads who signed in.
     * @param StaffSession    $staffSession    Keeps them in the session.
     * @param SignInForm      $signInForm      The sign-in page, shown again on a refusal.
     */
    public function __construct(
        private RequestInputs $requestInputs,
        private RequestSession $requestSession,
        private PageDocuments $pageDocuments,
        private StaffDealership $staffDealership,
        private FormTokens $formTokens,
        private Authenticator $authenticator,
        private StaffRepository $staffRepository,
        private StaffSession $staffSession,
        private SignInForm $signInForm,
    ) {
    }

    /**
     * @param ServerRequestInterface $serverRequest The posted form, with its session.
     *
     * @throws RuntimeException When the member or the dealership's name cannot be read (`QueryException`), or their
     *                          stored role is no role (`UnexpectedValueException`).
     * @throws LogicException   When the page does not fit the theme, or the request carries no session.
     *
     * @return PageResponse A full visit to `next` or /app, or the form again as 422.
     */
    #[Override]
    public function page(ServerRequestInterface $serverRequest): PageResponse
    {
        $inputValues = $this->requestInputs->read($serverRequest);
        $email = $inputValues->posted('email');
        $next = $inputValues->posted('next');
        // login() hands back what StaffRepository read with the credentials (AIC #238), so the member is read once.
        $signedIn = $this->authenticator->login($serverRequest, $email, $inputValues->posted('password'));
        $staffMember = $this->staffRepository->signedIn($signedIn);

        if ($staffMember === null) {
            return $this->refused($serverRequest, $email, $next);
        }

        $this->staffSession->remember($this->requestSession->read($serverRequest), $staffMember);

        return new PageFullVisit((new SameOriginPath('/app'))->resolve($next));
    }

    /**
     * @param ServerRequestInterface $serverRequest The refused post, with its session.
     * @param string                 $email         The email to show again.
     * @param string                 $next          Where to go after signing in.
     *
     * @throws RuntimeException When the dealership's name cannot be read.
     * @throws LogicException   When the page does not fit the theme, or the request carries no session.
     *
     * @return PageResponse The form again, 422, saying the email or password was wrong.
     */
    private function refused(ServerRequestInterface $serverRequest, string $email, string $next): PageResponse
    {
        $pageOutcome = $this->signInForm->page(
            $this->requestSession->read($serverRequest),
            $this->formTokens->guard($serverRequest),
            $email,
            $next,
            self::REFUSED,
            422,
            $this->staffDealership->name(),
        );

        return $this->pageDocuments->page($pageOutcome->regions, $pageOutcome->status, $pageOutcome->pageTitle());
    }
}
