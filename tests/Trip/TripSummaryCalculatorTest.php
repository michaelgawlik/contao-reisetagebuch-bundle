<?php

declare(strict_types=1);

namespace MichaelGawlik\ReisetagebuchBundle\Tests\Trip;

use MichaelGawlik\ReisetagebuchBundle\Trip\TripSummaryCalculator;
use PHPUnit\Framework\TestCase;

class TripSummaryCalculatorTest extends TestCase
{
    public function testTripWithoutPointsHasNoCountriesAndNoStart(): void
    {
        $summary = new TripSummaryCalculator()->calculate([3], []);

        $this->assertSame([], $summary->countries);
        $this->assertSame(0, $summary->startDate);
        $this->assertSame([3], $summary->filterTypes);
    }

    public function testCountriesFollowTheRouteAndAreUnique(): void
    {
        $summary = new TripSummaryCalculator()->calculate([], [
            $this->point(date: 300, country: 'KE'),
            $this->point(date: 100, country: 'ET'),
            $this->point(date: 200, country: 'et'),
        ]);

        $this->assertSame(['ET', 'KE'], $summary->countries);
    }

    public function testDraftsDoNotContributeCountriesOrTypes(): void
    {
        $summary = new TripSummaryCalculator()->calculate([1], [
            $this->point(date: 100, country: 'ET'),
            $this->point(date: 200, country: 'ER', published: false, types: [7]),
        ]);

        $this->assertSame(['ET'], $summary->countries);
        $this->assertSame([1], $summary->filterTypes);
    }

    public function testStartIsTheEarliestPointIncludingDrafts(): void
    {
        $summary = new TripSummaryCalculator()->calculate([], [
            $this->point(date: 500),
            $this->point(date: 150, published: false),
            $this->point(date: 0),
        ]);

        $this->assertSame(150, $summary->startDate);
    }

    public function testPointsAtSeaHaveNoCountry(): void
    {
        $summary = new TripSummaryCalculator()->calculate([], [
            $this->point(date: 100, country: ''),
            $this->point(date: 200, country: 'GR'),
        ]);

        $this->assertSame(['GR'], $summary->countries);
    }

    public function testFilterTypesAreTripTypesPlusDifferingPointTypes(): void
    {
        // Camper-Reise mit einem Wandertag
        $summary = new TripSummaryCalculator()->calculate([2, 5], [
            $this->point(date: 100),
            $this->point(date: 200, types: [9]),
            $this->point(date: 300, types: [2]),
        ]);

        $this->assertSame([2, 5, 9], $summary->filterTypes);
    }

    public function testFilterCompanionsAreTripCompanionsPlusThoseOfPublishedPoints(): void
    {
        // Reise mit Maik (5) und Manu (6); ein Punkt mit Fruits (9), ein Entwurf mit Anna (11)
        $summary = new TripSummaryCalculator()->calculate([], [
            $this->point(date: 100, companions: [9, 5]),
            $this->point(date: 200, published: false, companions: [11]),
        ], [6, 5]);

        $this->assertSame([5, 6, 9], $summary->filterCompanions);
    }

    /**
     * @param list<int> $types
     *
     * @param list<int> $companions
     *
     * @return array{published: bool, country: string, date: int, types: list<int>, companions: list<int>}
     */
    private function point(int $date, string $country = '', bool $published = true, array $types = [], array $companions = []): array
    {
        return ['published' => $published, 'country' => $country, 'date' => $date, 'types' => $types, 'companions' => $companions];
    }
}
