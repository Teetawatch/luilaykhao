<?php

namespace Tests\Feature;

use App\Models\ScheduleExpense;
use App\Models\ScheduleStaffAssignment;
use App\Services\CurrencyService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\FlightTripFixtures;
use Tests\TestCase;

/** จดค่าใช้จ่ายเป็นเงินต่างประเทศ — ยอดบาทยังเป็นยอดจริงของทุกการคำนวณ */
class ForeignCurrencyExpenseTest extends TestCase
{
    use FlightTripFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpFlightTrip('2027-03-11 10:00');
        Cache::flush();
    }

    private function split(array $data): TestResponse
    {
        return $this->actingAs($this->owner, 'sanctum')->postJson("/api/v1/schedules/{$this->schedule->id}/shared-expenses", [
            'title' => 'ราเมง', 'payer_passenger_id' => $this->traveller->id, 'split_mode' => 'equal',
            'passenger_ids' => [$this->traveller->id, $this->second], ...$data,
        ]);
    }

    private int $second;

    private function withFriend(): void
    {
        $this->second = $this->travellerNamed('สมหญิง ใจงาม')->id;
    }

    public function test_the_rate_is_offered_with_its_source(): void
    {
        Http::fake(['open.er-api.com/*' => Http::response(['result' => 'success', 'time_last_update_unix' => now()->timestamp, 'rates' => ['THB' => 1, 'JPY' => 4.0, 'USD' => 0.03]])]);

        $data = $this->actingAs($this->owner, 'sanctum')
            ->getJson("/api/v1/currency-rates?schedule_id={$this->schedule->id}")->assertOk()->json('data');

        $this->assertSame('JPY', $data['default']);
        $this->assertEqualsWithDelta(0.25, collect($data['currencies'])->firstWhere('code', 'JPY')['rate'], 0.0001);
        $this->assertNotEmpty($data['attribution']['url']);
    }

    public function test_the_form_still_works_when_the_rate_source_is_down(): void
    {
        Http::fake(fn () => throw new ConnectionException('down'));

        $data = $this->actingAs($this->owner, 'sanctum')
            ->getJson("/api/v1/currency-rates?schedule_id={$this->schedule->id}")->assertOk()->json('data');

        $this->assertNull(collect($data['currencies'])->firstWhere('code', 'JPY')['rate']);
    }

    public function test_a_shared_expense_keeps_the_foreign_amount(): void
    {
        $this->withFriend();
        $this->split(['amount' => 480, 'currency' => 'JPY', 'original_amount' => 2000, 'exchange_rate' => 0.24])->assertSuccessful();

        $this->assertDatabaseHas('trip_shared_expenses', ['currency' => 'JPY', 'original_amount' => 2000]);
        // บาทต้องมาจากเรทที่ส่งมา ไม่ใช่ตัวเลขลอย ๆ
        $this->split(['amount' => 900, 'currency' => 'JPY', 'original_amount' => 2000, 'exchange_rate' => 0.24])->assertStatus(422);
    }

    public function test_the_staff_ledger_records_the_foreign_amount(): void
    {
        $staff = $this->team('staff');
        ScheduleStaffAssignment::create(['schedule_id' => $this->schedule->id, 'user_id' => $staff->id]);

        $this->actingAs($staff, 'sanctum')->post("/api/v1/staff/schedules/{$this->schedule->id}/ledger", [
            'kind' => 'expense', 'category' => 'food', 'name' => 'มื้อเย็น', 'amount' => 2400,
            'currency' => 'JPY', 'original_amount' => 10000, 'exchange_rate' => 0.24,
            'slip' => UploadedFile::fake()->image('r.jpg'),
        ], ['Accept' => 'application/json'])->assertSuccessful();

        $row = ScheduleExpense::sole();
        $this->assertSame('JPY', $row->currency);
        $this->assertEquals(2400, $row->amount);
    }

    public function test_an_old_app_editing_only_the_title_keeps_the_currency(): void
    {
        $fields = app(CurrencyService::class);
        $current = ['amount' => 480.0, 'currency' => 'JPY', 'original_amount' => 2000, 'exchange_rate' => 0.24];

        $this->assertSame('JPY', $fields->fields([], 480.0, $current)['currency']);
        $this->assertNull($fields->fields([], 500.0, $current)['currency']);
    }
}
