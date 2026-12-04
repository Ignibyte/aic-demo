# Downloads

Files staff download from a vehicle's page, which the app keeps in AIC's private files and serves through its Stream kind (#36). It requires `staff`, `inventory` and `photos`. Its routes sit under the vehicle's page, as `panels`' do: inventory's `Controller/` folder is at its cap of 15, and `photos` knows a vehicle by its id alone, so it cannot read a VIN without requiring `inventory`, which requires it.

| Route | Class | Answer |
|---|---|---|
| `GET /app/inventory/{vin}/photos.zip` | `PhotoBundleStream` | The vehicle's photos as one ZIP, saved as `{VIN}-photos.zip`; 404 for no vehicle or no bundle yet. |

`PhotoBundleDownloads`, in `Service/`, reads the route's VIN through inventory's `VehicleRecords`, which checks it as a VIN before any query, checks that a member of staff is signed in (any role: the ZIP holds the photos the vehicle's page shows them), and gives the bundle's key from photos' `PhotoBundles::key()` once it is written, or an empty key. `PhotoBundleStream` reads the request's values and session once, throws `RouteNotFoundException` (404) for an empty key, and otherwise answers `PrivateFiles::download()` as `PhotoBundles::ZIP`, saved as `{VIN}-photos.zip`. Everything about the answer is AIC's `FileDownload`: the strong ETag, `Last-Modified`, `Cache-Control: private, no-cache`, `Accept-Ranges`, a `Range` (206, 416), `If-Range`, and `If-None-Match` and the other conditions (304, 412). No code here reads a range or writes a header. A signed-out request goes to sign-in from staff's protected `/app` prefix before the route is reached.

The bundle is written by photos' `photo-bundle` job, which inventory's photo routes queue after a change, so the ZIP is there a moment after the worker runs, and the link to it shows on the vehicle's page once it is. See the photos README for the archive.

The brochure the ticket also asked for is not here. It is for visitors, not staff, so storefront builds it from its view of the car and serves it below the car's page (#44, with AIC #265); see storefront's README.
