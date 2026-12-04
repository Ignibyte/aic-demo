# Storefront

Ridgeway Motors' public side, for customers (#17): the cars for sale at `/cars`, each car's page and photos below it, the same cars as JSON at `/api/vehicles` for listing partners, and as XML at `/feeds/vehicles.xml` for listing sites, with their VINs (#37). Nobody signs in to it, and nothing under it is protected. The module requires `inventory`, whose exported `ListedVehicleRepository` gives the cars for sale; `photos`, whose exported `VehiclePhotos` gives their photos; `staff`, for `PageOutcome`, the regions, status and title (or the path to go to) a page's flow answers; `settings`, for the dealership's profile (#22) and the site's address the XML feed's URLs start with (#37); and `finance`, for the car's payment calculator (#26).

## What the public sees

Only vehicles whose status is `in_stock`: `ListedVehicleRepository` reads no other row, so a sold car or one on hold is never listed, never found by its slug and never served a photo. Each row reaches this module as inventory's `ListedVehicle`, which has no VIN and no cost, so no public page and no JSON answer can show them; nothing here reads a customer. `/feeds/vehicles.xml` is the one public answer with a VIN, and it shows no cost: listing sites match a dealer's cars by VIN, so the XML feed reads them through inventory's `FeedListing`, which adds the VIN and nothing else (see [The XML feed](#the-xml-feed)).

## Slugs

A car's page is `/cars/{slug}`, the slug `{year}-{make}-{model}-{key}`: lower case, each run of characters other than `a-z` and `0-9` one hyphen, none at either end, and the key the first 6 hex digits of the SHA-256 of the VIN, which inventory works out (`2023-volkswagen-tiguan-9f381a`). The key is the same on every database and on both of gate:23's passes, where a row id is not, and it does not show the VIN. `CarSlugs` writes a slug and reads one back into its year and key; `CarFinder` asks inventory for the car in stock of that year with that key and answers it only when its own slug is the one asked for, so `/cars/2023-ford-tiguan-9f381a` answers 404.

## The layout

Every page goes through `StorePages`, which builds the regions of the theme's `store` layout as a `PageOutcome`, which the page's controller passes to `PageDocuments::page()` with `ThemeLayoutName::Store`: the theme's `StoreHeader` (the dealership's name, linked to `/cars`) in `masthead`, the page's parts in `content` and the `StoreFooter` (the name, then the dealership's address, phone and hours, those given) in `colophon`, in one column, with no drawer. The name, address, phone and hours are the dealership's profile, which `settings`' exported `DealershipProfiles` reads on each page (#22), so an admin's save shows on the next page; until the first save they are the defaults, Ridgeway Motors open Monday to Saturday, 09:00 to 18:00. The staff blocks place themselves in `sidebar` (the navigation), `header` (the account menu or the sign-in link) and `footer` (the site footer), which the `store` layout does not have, and AIC skips a block for a region its layout does not place, so none of them shows on a public page, whoever is signed in. Only `StorePages` builds the public header, so no staff page shows it. The layout's Tessera identity is `lotline-store`: a visit between a staff page and a public one loads a whole document.

`StorePages::missing()` is the 404 for a car that is sold, on hold or unknown, in the same layout, with a link back to the list.

## The list

`CarListPage` answers `GET /cars` with the parts `CarListing` builds: the heading, the theme's `FilterBar`, then the results, keyed `results` and anchored `car-results`. The results are an AIC `SourcedComponent`: `CarResults` holds the repository and the parsed query and counts, pages and reads the cars in `build()`, which the render pass calls only when it renders them. `CarTiles` lays them out as the theme's `TableResults`, holding a `CarGrid` (a card per car, 12 a page: its main photo or "No photo yet", its year, make and model, its mileage and its price, linked to its page) and, past one page, its `Pagination`. The filter form and each page link target `@car-results`, so with JavaScript Tessera answers them with the results alone and pushes the URL; with JavaScript off they are plain GETs.

| Parameter | What it does | Default |
|---|---|---|
| `make` | One make for sale | every make |
| `year` | One model year for sale | every year |
| `min_price`, `max_price` | List price bounds, whole dollars, 1 to 7 digits | no bound |
| `sort` | `price` (low to high) or `-price` (high to low) | newest on the lot first |
| `page` | The page, 1 to 9999 | 1 |

`CarQueries` checks each parameter on its own: one that is missing, unknown or malformed falls back to its default and leaves the others alone, and a page past the last shows the first. `CarLinks` writes each page link with only the parameters that differ from their defaults. Each order ends with the VIN, inside inventory, so a page's cars are the same on every request.

## A car

`CarPage` answers `GET /cars/{slug}` with the theme's `CarProfile`, which `CarProfiles` builds: the car's photos in the theme's `PhotoGallery` with no controls, in the order they were added, the first the main one, each `alt` naming the car and the photo's number; its title, trim and price; its year, make, model, trim, body style, mileage and colour, as `DetailCard`'s `Fact`s; and finance's payment calculator at the car's price and the dealership's default APR (#26), under the price in the same card. `CarPages` reads the profile once through `StorePages::profile()`, takes its APR for the calculator, and hands the profile back to `StorePages::page()` for the header and footer, so the page still reads it once. The calculator works in the browser alone; finance's README says how. `CarPhotoStream` serves a photo at `GET /cars/{slug}/photos/{position}` through photos' `VehiclePhotos::download()`, so AIC answers its ETag, conditions and ranges; a car not for sale, or an empty position, answers 404. Each image's source is `VehiclePhoto::source()`, the photo's URL in AIC's public files (#23), `/files/photos/{sha256}.{extension}`, which the framework serves before any session; the list's cards and the feed name the same URLs. A public file is public: once the car is sold its page and `CarPhotoStream` answer 404, and its photo stays at its `/files/` URL. `StoreServices` takes the public pages' frame (`StorePages`) and the public files, which keeps its generated part one short method.

Below the car sit two lead forms (#18), "Ask about this car" and "Book a test drive", side by side in the theme's `PanelGrid`. `CarPages` builds the car's page for `CarPage` and for the two posts, `POST /cars/{slug}/inquiry` (`CarInquiryPost`) and `POST /cars/{slug}/test-drive` (`CarTestDrivePost`). The panels, the checks, the recording and the notifications are the `leads` module's: storefront requires it and calls its exported `LeadDesk`. A post finds its car as the page does, so a car not for sale answers 404; otherwise the page answers 200 with the sent form's panel thanked, or 422 with it refused, and Tessera swaps that panel alone.

## The brochure

Each car for sale has a one-page brochure (#44): print-styled HTML that the browser prints, kept in AIC's private files and opened from the car's page. The `brochures` module holds its key (`brochures/{vehicle id}.html`), its queue and its file's type (`Brochures::HTML`), and storefront's controllers send the file; storefront requires it, and inventory requires it too, to queue the job when it changes a vehicle (see inventory's README). Storefront requires inventory, so that shared piece cannot sit here.

The `car-brochure` job (`Job/WriteBrochure`) takes the vehicle's id. It reads the car through inventory's `ListedVehicleRepository::listing()`, from the `vehicle_listings` view, so it sees what the public pages see: no VIN, no cost. For a car for sale it has `CarProfiles::brochure()` build the theme's `CarBrochure` from the same facts and photos the car's page shows (the first 5 photos, so a car with 12 still prints on one page) and the dealership's name, address, phone and hours from `StorePages::profile()`. It puts that, keyed `brochure`, in the theme's `brochure` layout through AIC's `PageDocuments::content()`, titled `{year make model} brochure`, and keeps it with AIC's `PageFiles::put()` (AIC #265). AIC builds `PageFiles` only for the console, so the job asks for it and puts the page at `Brochures::key()`. For a car that is not for sale (sold, on hold, deleted) the job deletes the brochure, so no brochure shows what is no longer so. A payload that names no vehicle fails; a read or a write that fails throws, and the queue retries.

The `brochure` layout is the theme's `html--brochure.phtml` and `page--brochure.phtml`: no header, drawer, chat or comparison dock, and `data-theme="light"`, so it looks and prints the same whatever theme the visitor's browser picks. The print rules are in the theme's stylesheet under `@media print` (`frontend/lotline.css`, built into `assets/lotline.css`): page margins, the sheet without its box, the photos and the facts each kept on one page, and the line that says how to print hidden. A kept page has no visitor, so it carries no CSRF token. Its stylesheet and photos are linked by root-relative URLs, so a copy opened from disk has neither; that is AIC's known limit (AIC #265), not something this module works around.

| Route | Class | Answer |
|---|---|---|
| `GET /cars/{slug}/brochure` | `CarBrochureStream` | The brochure inline, `text/html; charset=utf-8`, so the browser opens it with its styles. |
| `GET /cars/{slug}/brochure/download` | `CarBrochureDownloadStream` | The same file as an attachment named `{slug}-brochure.html`. |

Both go through `CarFinder::brochure()`, which finds the car as its page does and answers the brochure's key, which the controller sends through AIC's `PrivateFiles::download()` as `Brochures::HTML`: a `FileDownload`, which sends the strong ETag, `Last-Modified`, `Cache-Control: private, no-cache` and `Accept-Ranges`, and answers a range (206, 416) and conditions (304, 412). The download's name is the car's own slug (`CarFinder::brochureName()`), which `CarFinder` accepts only when it is the route's, so nothing a client sent reaches it. A car not for sale, a slug that is not its own, or no brochure yet answers 404. Once the brochure is kept, `CarPages` puts the theme's `BrochureLinks`, keyed `brochure`, between the profile and the lead forms: "View the brochure" and "Download the brochure" (with `download`), plain links that work with JavaScript off.

## The feed

`VehicleFeedApi` answers `GET /api/vehicles` with `{"vehicles": [...]}`: every car for sale in the list's first order (newest on the lot first, then by VIN). `?make=` keeps one make, matched without regard to case; a make not for sale, or a list of makes (`make[]=…`), answers an empty list rather than every car. `VehicleFeedItemApi` answers `GET /api/vehicles/{slug}` with one car's object, or `{"error": "No vehicle for sale has that slug."}` with 404. Each car, a `FeedVehicle`, is:

| Field | What it is |
|---|---|
| `slug`, `path` | Its slug and its page's path |
| `year`, `make`, `model`, `trim`, `body_style`, `mileage`, `exterior_colour` | What it is |
| `price` | Its list price as a decimal string, `"28995.00"` |
| `photos` | Each photo's path, the main one first |

Paths are relative to the site, so both of gate:23's sites answer the same bytes. The list's page and the feed read their cars' photos in one statement, `CarFinder::photosOf()` over photos' `VehiclePhotos::photosOf()` (#25: the profiler showed `/cars` reading them once a car, 12 statements a page).

## The XML feed

`VehicleXmlFeedApi` answers `GET /feeds/vehicles.xml` (#37) for listing sites with an `XmlResponse` (AIC #233) whose `XmlDocument` `Service/Feed/VehicleXmlFeed` builds from typed values; nothing here writes XML as text. It holds a `vehicles` element and a `vehicle` for each car for sale, in the list's first order, as `/api/vehicles` has them; a car on hold or sold is not in it. It takes no parameter. Each `vehicle` holds:

| Element | What it is |
|---|---|
| `vin` | Its VIN, from inventory's `FeedListing` |
| `year`, `make`, `model`, `trim`, `mileage` | What it is |
| `price` | Its list price as a decimal string, `28995.00` |
| `url` | Its page's absolute URL |
| `photos` | A `photo` with each photo's absolute URL, the main one first; empty for a car with none |

A listing site fetches the URLs from elsewhere, so they are absolute: settings' exported `SettingsConfig::$siteUrl` before the path, never a request's Host, and the same on both of gate:23's sites. The photos of every car are read in one statement, as the JSON feed's are. The controller hands AIC the request, so the answer carries a strong `ETag`, the SHA-256 of the body, with `Cache-Control: private, no-cache`, and a matching `If-None-Match` answers 304 with no body (AIC #269). The feed's schema is `tests/browser/fixtures/vehicle-feed.xsd`; `tests/browser/vehicle-feed-xml.spec.ts` validates the feed against it with `xmllint`. `src/Service/` is at gate:26's cap, so the builder sits in `src/Service/Feed/`.

## The chat's dock

Every store page carries the chat's dock (#32) after the footer in `colophon`, built by chat's exported `ChatDesk` (`dock()` for a car's page and `/chat`, `pageDock()` for any other store page) and handed to `StorePages`: the visitor's open chat on every page, which a Tessera visit keeps as the same node; else, on a car's page, the start form, posting to `POST /cars/{slug}/chat` (`CarChatPost`), which `CarPages::chat()` answers with the car's page and the dock open (200) or the start refused (422). `StorePages::page()`, `missing()` and `framed()` take the dock as a `?KeyedComponent`; `CarListPage` and `CarPages` build it. `CarListPage`, `ComparePage`, a missing car's 404 (`CarPage`) and `/chat` (`ChatPage`) ask for the guard fields only when `ChatDesk::chatting()` finds an open chat, so a page with no dock issues no form token and starts no session. The visitor's framed chat pages sit here too, in `Form/ChatAnswers.php`, since `src/Service/` is at its cap: `GET /chat` (`ChatPage`), the chat on a page of its own; `POST /chat/messages` (`ChatMessagePost`), 303 back to the store page it came from, or the send form's fragment with the `chatSent` patch for Tessera, 422 refused, 409 with no chat open; and `POST /chat/end` (`ChatEndPost`), 303 back. Each controller reads the request once (`RequestInputs::read()`), the session (`RequestSession::read()`) and the forms' guard fields (`FormTokens::guard()`), hands those values to `CarPages` or `ChatAnswers`, and builds the answer itself: the page, the redirect, or for Tessera the page with its `chatSent` patch. The chat module's README says the rest.

## The comparison's dock

Every store page carries the comparison's dock (#33) last in `colophon`, after the footer and the chat's dock: the theme's `CompareDock`, keyed `compare`, which `StorePages::framed()` places, its drawer keyed `drawer` and anchored `compare-drawer`. The drawer is empty unless the page hands one in, which only the compare module's `/compare` does. Each car's tile in the list and each car's page carry a Compare tick, its value the car's slug, which `CarTiles` and `CarProfiles` hand the theme's `CarTile` and `CarProfile`. The module exports `StorePages`, `CarSlugs` and `CarFigures`, so `/compare` is framed, linked and written as the store's other pages are. The compare module's README says the rest.
