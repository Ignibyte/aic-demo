<?php

declare(strict_types=1);

namespace App\Storefront\Service;

use AIC\Component\Domain\GuardFields;
use AIC\Component\Domain\KeyedComponent;
use AIC\Http\Domain\InputValues;
use AIC\Session\Contracts\Session;
use App\Chat\Service\ChatDesk;
use App\Inventory\Entity\ListedVehicle;
use App\Leads\Enum\LeadKind;
use App\Leads\Service\LeadDesk;
use App\Staff\Entity\PageOutcome;
use App\Theme\Components\PanelGrid\PanelGrid;
use Throwable;

/**
 * A car's public page (#17, #18): its photos, details and price, with finance's payment calculator under the price at
 * the dealership's APR (#26), and below them the two lead forms, "Ask about this car" and "Book a test drive", which
 * leads' `LeadDesk` builds and records. The page reads the dealership's profile once, for the APR and the frame. Shown
 * to a GET with both forms blank, and answering a sent form with that form thanked (200) or refused (422) in its
 * panel. A car that is not in stock, or a slug that is not its own, answers 404 for a post as for the page. The page's
 * chat dock (#32) is the start form for this car, or the visitor's open chat; a start posted below the car answers
 * the car's page with the dock open (200), or the start form again with its reason (422). Once the car's brochure is
 * kept (#44), its view and download links sit between the profile and the lead forms.
 */
final readonly class CarPages
{
    /**
     * @param StorePages  $storePages  The public pages' document.
     * @param CarFinder   $carFinder   Finds the car the slug names.
     * @param CarProfiles $carProfiles The car's profile.
     * @param LeadDesk    $leadDesk    The lead forms, and a sent one recorded.
     * @param ChatDesk    $chatDesk    A chat started on the car's page (#32).
     * @param CarSlugs    $carSlugs    The car's path, which the forms post below.
     */
    public function __construct(
        private StorePages $storePages,
        private CarFinder $carFinder,
        private CarProfiles $carProfiles,
        private LeadDesk $leadDesk,
        private ChatDesk $chatDesk,
        private CarSlugs $carSlugs = new CarSlugs(),
    ) {
    }

    /**
     * @param InputValues $inputValues The request's values, routed with the slug.
     *
     * @throws Throwable When the vehicles cannot be read or an entity type is malformed.
     *
     * @return ListedVehicle|null The car the slug names, for sale; null when it is sold, on hold, unknown or not the
     *                            car's own slug.
     */
    public function car(InputValues $inputValues): ?ListedVehicle
    {
        return $this->carFinder->car($inputValues->route('slug'));
    }

    /**
     * @param Session $session The visitor's session.
     *
     * @throws Throwable When the chat cannot be read.
     *
     * @return bool Whether the visitor has a chat open, so the 404's dock needs the guard fields.
     */
    public function chatting(Session $session): bool
    {
        return $this->chatDesk->chatting($session);
    }

    /**
     * @param LeadKind    $leadKind    Which form was sent.
     * @param InputValues $inputValues The posted form's values, routed with the slug.
     * @param Session     $session     The visitor's session.
     * @param GuardFields $guardFields The visitor's CSRF token and the honeypot, which the forms carry.
     *
     * @throws Throwable When the vehicles, their photos or the leads cannot be read or written, the lead's job cannot be
     *                   queued, recording the lead fails and is rolled back, or a key or a region does not fit the
     *                   theme.
     *
     * @return PageOutcome The car's page, the sent form thanked (200) or refused (422); or the 404.
     */
    public function send(
        LeadKind $leadKind,
        InputValues $inputValues,
        Session $session,
        GuardFields $guardFields,
    ): PageOutcome {
        $listedVehicle = $this->carFinder->car($inputValues->route('slug'));

        if (!$listedVehicle instanceof ListedVehicle) {
            return $this->missing($inputValues, $session, $guardFields);
        }

        $path = $this->carSlugs->path($listedVehicle);
        $leadReply = $this->leadDesk->send($inputValues, $guardFields, $leadKind, $listedVehicle, $path);

        return $this->page($listedVehicle, $leadReply->panels, $leadReply->status, $this->carDock($session, $guardFields, $listedVehicle));
    }

    /**
     * @param InputValues $inputValues The posted start form's values, routed with the slug.
     * @param Session     $session     The visitor's session.
     * @param GuardFields $guardFields The visitor's CSRF token and the honeypot, which the forms carry.
     *
     * @throws Throwable When the vehicles, their photos, the leads or the chats cannot be read or written, the
     *                   notification cannot be queued, or a key or a region does not fit the theme.
     *
     * @return PageOutcome The car's page, the dock open on the new chat (200) or the start refused (422); or the 404.
     */
    public function chat(InputValues $inputValues, Session $session, GuardFields $guardFields): PageOutcome
    {
        $listedVehicle = $this->carFinder->car($inputValues->route('slug'));

        return $listedVehicle instanceof ListedVehicle
            ? $this->started($listedVehicle, $inputValues, $session, $guardFields)
            : $this->missing($inputValues, $session, $guardFields);
    }

    /**
     * @param ListedVehicle $listedVehicle The car.
     * @param Session       $session       The visitor's session.
     * @param GuardFields   $guardFields   The visitor's CSRF token and the honeypot, which the forms carry.
     *
     * @throws Throwable When its photos, the profile or the chat cannot be read, an entity type is malformed, or a key or
     *                   a region does not fit the theme.
     *
     * @return PageOutcome The car's page with both forms blank.
     */
    public function show(ListedVehicle $listedVehicle, Session $session, GuardFields $guardFields): PageOutcome
    {
        $panels = $this->leadDesk->panels($guardFields, $this->carSlugs->path($listedVehicle));

        return $this->page($listedVehicle, $panels, 200, $this->carDock($session, $guardFields, $listedVehicle));
    }

    /**
     * @param InputValues      $inputValues The request's values, whose path a plain post from the dock comes back to.
     * @param Session          $session     The visitor's session.
     * @param GuardFields|null $guardFields The visitor's CSRF token and the honeypot, which the dock's forms carry; null
     *                                      when no chat is open, so the 404 issues no token.
     *
     * @throws Throwable When the profile or the chat cannot be read, or a region does not fit the theme.
     *
     * @return PageOutcome The 404 for a car that is sold, on hold or unknown, with the visitor's open chat.
     */
    public function missing(InputValues $inputValues, Session $session, ?GuardFields $guardFields): PageOutcome
    {
        $dock = $guardFields instanceof GuardFields
            ? $this->chatDesk->pageDock($inputValues, $session, $guardFields)
            : null;

        return $this->storePages->missing($dock);
    }

    /**
     * @param ListedVehicle $listedVehicle The car the start was posted below.
     * @param InputValues   $inputValues   The posted start form's values.
     * @param Session       $session       The visitor's session.
     * @param GuardFields   $guardFields   The visitor's CSRF token and the honeypot, which the forms carry.
     *
     * @throws Throwable When the vehicles, their photos, the leads or the chats cannot be read or written, the
     *                   notification cannot be queued, or a key or a region does not fit the theme.
     *
     * @return PageOutcome The car's page, the dock open on the new chat (200) or the start refused (422).
     */
    private function started(
        ListedVehicle $listedVehicle,
        InputValues $inputValues,
        Session $session,
        GuardFields $guardFields,
    ): PageOutcome {
        $path = $this->carSlugs->path($listedVehicle);
        $chatReply = $this->chatDesk->start($inputValues, $session, $listedVehicle, $path);
        $panels = $this->leadDesk->panels($guardFields, $path);
        $dock = $this->chatDesk->dock($session, $guardFields, $path, $path . '/chat', $chatReply, true);

        return $this->page($listedVehicle, $panels, $chatReply->status, $dock);
    }

    /**
     * @param Session       $session       The visitor's session.
     * @param GuardFields   $guardFields   The visitor's CSRF token and the honeypot, which the dock's forms carry.
     * @param ListedVehicle $listedVehicle The car.
     *
     * @throws Throwable When the chat or its messages cannot be read, a stored side is no side, or a type or a key is
     *                   malformed.
     *
     * @return KeyedComponent|null The car page's dock: the visitor's open chat, else the start form for this car.
     */
    private function carDock(Session $session, GuardFields $guardFields, ListedVehicle $listedVehicle): ?KeyedComponent
    {
        $path = $this->carSlugs->path($listedVehicle);

        return $this->chatDesk->dock($session, $guardFields, $path, $path . '/chat', null, false);
    }

    /**
     * @param ListedVehicle        $listedVehicle  The car.
     * @param list<KeyedComponent> $panels         Its lead panels.
     * @param int                  $status         200, or 422 after a refused form.
     * @param KeyedComponent|null  $keyedComponent The chat's dock.
     *
     * @throws Throwable When its photos or the profile cannot be read, an entity type is malformed, or a key or a region
     *                   does not fit the theme.
     *
     * @return PageOutcome The car's page: its profile with its calculator, its brochure's links once it is kept, then
     *                     the lead panels side by side, and the chat's dock.
     */
    private function page(
        ListedVehicle $listedVehicle,
        array $panels,
        int $status,
        ?KeyedComponent $keyedComponent,
    ): PageOutcome {
        $dealershipProfile = $this->storePages->profile();
        $parts = [new KeyedComponent('car', $this->carProfiles->profile($listedVehicle, $dealershipProfile->aprBasisPoints))];

        $brochureLinks = $this->carFinder->brochureLinks($listedVehicle);

        if ($brochureLinks !== null) {
            $parts[] = new KeyedComponent('brochure', $brochureLinks);
        }

        $parts[] = new KeyedComponent('leads', new PanelGrid($panels));

        return $this->storePages->framed($dealershipProfile, $listedVehicle->title(), $parts, $status, $keyedComponent);
    }
}
