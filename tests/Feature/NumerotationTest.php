<?php

namespace Tests\Feature;

use App\Models\Culture;
use App\Models\User;
use App\Services\PlantationService;
use App\Services\VenteService;
use App\Support\Numerotation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class NumerotationTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, array{string}> */
    public static function clesMensuelles(): array
    {
        return collect(['VTE', 'PLT', 'BL', 'TRT', 'INV', 'TSK', 'IR', 'RQ', 'OT', 'INS', 'FT', 'MNT', 'PAT', 'MC'])
            ->mapWithKeys(fn (string $cle): array => [$cle => [$cle]])->all();
    }

    #[DataProvider('clesMensuelles')]
    public function test_monthly_references_never_repeat_and_fit_their_column(string $cle): void
    {
        $references = [];
        foreach (['2026-11-15', '2026-12-15', '2027-01-15', '2027-11-15'] as $date) {
            $this->travelTo(Carbon::parse($date));
            $references[] = Numerotation::suivant($cle, true);
            $references[] = Numerotation::suivant($cle, true);
        }

        $this->assertCount(8, array_unique($references));
        foreach ($references as $reference) {
            $this->assertLessThanOrEqual(24, strlen($reference));
        }
    }

    public function test_sales_and_plantations_can_be_created_every_month(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $culture = Culture::query()->create(['code' => 'T', 'nom' => 'Test', 'unite_travail' => 'm2', 'unite_recolte' => 'kg', 'actif' => true]);

        foreach (['2027-01-15' => '2027-01', '2027-02-15' => '2027-02'] as $date => $mois) {
            $this->travelTo(Carbon::parse($date));
            $this->assertSame("VTE-{$mois}-0001", app(VenteService::class)->creer(['date' => $date])->reference);
            $this->assertSame("PLT-{$mois}-0001", app(PlantationService::class)->planter(['culture_id' => $culture->id, 'lieu' => $date, 'j0' => $date])->reference);
        }
    }
}
