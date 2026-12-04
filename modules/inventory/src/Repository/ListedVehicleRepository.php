<?php

declare(strict_types=1);

namespace App\Inventory\Repository;

use AIC\Database\Contracts\QueryException;
use AIC\Database\Contracts\Row;
use AIC\Entity\Application\EntityQuery;
use AIC\Entity\Application\EntityStore;
use AIC\Entity\Domain\Comparison;
use App\Inventory\Entity\Feed\FeedListing;
use App\Inventory\Entity\ListedVehicle;
use App\Inventory\Entity\ListingQuery;
use App\Inventory\Entity\VehicleTable;
use App\Inventory\Enum\VehicleStatus;
use InvalidArgumentException;
use UnexpectedValueException;

use function hash;
use function in_array;
use function substr;

/**
 * The vehicles for sale, for the public side (#17): only the rows in stock, never one sold or on hold. The makes and
 * years for sale, a page of what a `ListingQuery` keeps and its count, every one of a make for the feed, the one a
 * year and a key name, the one an id names for its brochure (#44), and those a comparison names by key (#33). Every
 * read is of `vehicles` whose status is `in_stock`, and each car's key, the first 6 hex digits of the SHA-256 of its
 * VIN, is worked out here as each row is read (#50), so the key has that one source and no SQL works it out. Each row
 * is read as a `ListedVehicle`, so the VIN and the cost stay here; only the XML feed for listing sites (#37) reads
 * every car as a `FeedListing`, which adds the VIN and nothing else.
 */
final readonly class ListedVehicleRepository
{
    /**
     * @param EntityStore          $entityStore          The entity store.
     * @param VehicleRowRepository $vehicleRowRepository Reads a row into a vehicle.
     * @param VehicleTable         $vehicleTable         The `vehicles` entity type.
     */
    public function __construct(
        private EntityStore $entityStore,
        private VehicleRowRepository $vehicleRowRepository,
        private VehicleTable $vehicleTable = new VehicleTable(),
    ) {
    }

    /**
     * @throws QueryException           When the query fails.
     * @throws InvalidArgumentException When the entity type is malformed.
     *
     * @return list<string> Every make for sale, in alphabetical order.
     */
    public function makes(): array
    {
        return $this->inStock()->totals()->values('make');
    }

    /**
     * @throws QueryException           When the query fails.
     * @throws InvalidArgumentException When the entity type is malformed.
     *
     * @return list<string> Every model year for sale, the oldest first.
     */
    public function years(): array
    {
        return $this->inStock()->totals()->values('year');
    }

    /**
     * @param ListingQuery $listingQuery What the list was asked for.
     *
     * @throws QueryException           When the query fails.
     * @throws InvalidArgumentException When the entity type is malformed.
     *
     * @return int How many vehicles for sale it keeps.
     */
    public function count(ListingQuery $listingQuery): int
    {
        return $this->matching($listingQuery)->totals()->count();
    }

    /**
     * @param ListingQuery $listingQuery What the list was asked for.
     * @param int          $limit        How many vehicles a page holds, at least 1.
     * @param int          $offset       How many come before the page.
     *
     * @throws QueryException           When the query fails.
     * @throws InvalidArgumentException When the limit is below 1 or the offset negative.
     * @throws UnexpectedValueException When a stored status is no status.
     *
     * @return list<ListedVehicle> The page's vehicles, in the query's order and then by VIN.
     */
    public function page(ListingQuery $listingQuery, int $limit, int $offset): array
    {
        $entityQuery = match ($listingQuery->sort) {
            ListingQuery::PRICE => $this->matching($listingQuery)->orderBy('list_price'),
            ListingQuery::PRICE_DESCENDING => $this->matching($listingQuery)->orderByDescending('list_price'),
            default => $this->matching($listingQuery)->orderByDescending('added_on'),
        };

        return $this->listed($entityQuery->orderBy('vin')->limit($limit)->offset($offset));
    }

    /**
     * @param string $make A make; empty for every one.
     *
     * @throws QueryException           When the query fails.
     * @throws InvalidArgumentException When the entity type is malformed.
     * @throws UnexpectedValueException When a stored status is no status.
     *
     * @return list<ListedVehicle> Every vehicle of it for sale, newest on the lot first and then by VIN, as the
     *                             public list's first page orders them.
     */
    public function all(string $make): array
    {
        $entityQuery = $this->inStock();

        if ($make !== '') {
            $entityQuery->where('make', $make);
        }

        return $this->listed($this->newest($entityQuery));
    }

    /**
     * Every car for sale for the XML feed (#37), in the order `all()` gives, each with its VIN and still no cost.
     *
     * @throws QueryException           When the query fails.
     * @throws InvalidArgumentException When the entity type is malformed.
     * @throws UnexpectedValueException When a stored status is no status.
     *
     * @return list<FeedListing> Every vehicle for sale, newest on the lot first and then by VIN.
     */
    public function feed(): array
    {
        $feedListings = [];

        foreach ($this->newest($this->inStock())->rows() as $row) {
            $feedListings[] = new FeedListing($this->vehicle($row), $row->string('vin'));
        }

        return $feedListings;
    }

    /**
     * @param int    $year A model year.
     * @param string $key  A key, the first 6 hex digits of the SHA-256 of a VIN.
     *
     * @throws QueryException           When the query fails.
     * @throws InvalidArgumentException When the entity type is malformed.
     * @throws UnexpectedValueException When a stored status is no status.
     *
     * @return ListedVehicle|null The vehicle for sale of that year with that key; null when none is.
     */
    public function find(int $year, string $key): ?ListedVehicle
    {
        foreach ($this->compared([$key]) as $listedVehicle) {
            if ($listedVehicle->year === $year) {
                return $listedVehicle;
            }
        }

        return null;
    }

    /**
     * The car a brochure is written for (#44), read from the vehicles in stock by its row's id, so the brochure has the
     * columns and the key the public pages have.
     *
     * @param int $vehicleId A vehicle's id.
     *
     * @throws QueryException           When the query fails.
     * @throws InvalidArgumentException When the entity type is malformed.
     * @throws UnexpectedValueException When a stored status is no status.
     *
     * @return ListedVehicle|null The vehicle with that id, when it is for sale; null when it is sold, on hold or gone.
     */
    public function listing(int $vehicleId): ?ListedVehicle
    {
        return $this->listed($this->inStock()->where('id', $vehicleId)->limit(1))[0] ?? null;
    }

    /**
     * The cars a comparison asks for (#33), in one read of the vehicles in stock, kept by key. A key may be shared by two
     * cars, so the caller keeps only those whose whole slug is the one it was asked for.
     *
     * @param list<string> $keys Keys, each the first 6 hex digits of the SHA-256 of a VIN; empty for none.
     *
     * @throws QueryException           When the query fails.
     * @throws InvalidArgumentException When the entity type is malformed.
     * @throws UnexpectedValueException When a stored status is no status.
     *
     * @return list<ListedVehicle> The vehicles for sale with one of those keys, by VIN; none for no key.
     */
    public function compared(array $keys): array
    {
        if ($keys === []) {
            return [];
        }

        $listedVehicles = [];

        foreach ($this->listed($this->inStock()->orderBy('vin')) as $listedVehicle) {
            if (!in_array($listedVehicle->key, $keys, true)) {
                continue;
            }

            $listedVehicles[] = $listedVehicle;
        }

        return $listedVehicles;
    }

    /**
     * @param ListingQuery $listingQuery What the list was asked for.
     *
     * @throws InvalidArgumentException When the entity type is malformed.
     *
     * @return EntityQuery The vehicles for sale its filters keep; a list price is never below 0, so the lowest bound
     *                     is always set.
     */
    private function matching(ListingQuery $listingQuery): EntityQuery
    {
        $entityQuery = $this->inStock()->where('list_price', $listingQuery->minPrice ?? 0, Comparison::GreaterOrEqual);

        if ($listingQuery->maxPrice !== null) {
            $entityQuery->where('list_price', $listingQuery->maxPrice, Comparison::LessOrEqual);
        }

        if ($listingQuery->year !== null) {
            $entityQuery->where('year', $listingQuery->year);
        }

        return $listingQuery->make === ''
            ? $entityQuery
            : $entityQuery->where('make', $listingQuery->make);
    }

    /**
     * @throws InvalidArgumentException When the entity type is malformed.
     *
     * @return EntityQuery The vehicles in stock, never one sold or on hold.
     */
    private function inStock(): EntityQuery
    {
        return $this->entityStore->query($this->vehicleTable->type())->where('status', VehicleStatus::InStock->value);
    }

    /**
     * @param EntityQuery $entityQuery Vehicles.
     *
     * @throws InvalidArgumentException When a column is not the entity type's.
     *
     * @return EntityQuery Them in the public list's first order, newest on the lot first and then by VIN, which `all()`
     *                     and `feed()` share, so the JSON and XML feeds list the cars alike.
     */
    private function newest(EntityQuery $entityQuery): EntityQuery
    {
        return $entityQuery->orderByDescending('added_on')->orderBy('vin');
    }

    /**
     * @param EntityQuery $entityQuery Vehicles, ordered and bounded.
     *
     * @throws QueryException           When the query fails.
     * @throws UnexpectedValueException When a stored status is no status.
     *
     * @return list<ListedVehicle> Each, as the public side sees it.
     */
    private function listed(EntityQuery $entityQuery): array
    {
        $listedVehicles = [];

        foreach ($entityQuery->rows() as $row) {
            $listedVehicles[] = $this->vehicle($row);
        }

        return $listedVehicles;
    }

    /**
     * Reads the row through `VehicleRowRepository`, as the staff list does, then keeps what the public may see.
     *
     * @param Row $row A row of the vehicles in stock.
     *
     * @throws QueryException           When a column is missing or of another type.
     * @throws UnexpectedValueException When its status is no status.
     *
     * @return ListedVehicle The vehicle, its key worked out from its VIN, which goes no further.
     */
    private function vehicle(Row $row): ListedVehicle
    {
        $vehicle = $this->vehicleRowRepository->vehicle($row);

        return new ListedVehicle(
            $row->int('id'),
            substr(hash('sha256', $vehicle->vin), 0, 6),
            $vehicle->year,
            $vehicle->make,
            $vehicle->model,
            $vehicle->trim,
            $vehicle->bodyStyle,
            $vehicle->mileage,
            $vehicle->exteriorColour,
            $vehicle->price->list,
        );
    }
}
