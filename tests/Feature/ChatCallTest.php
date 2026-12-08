<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\BookingMember;
use App\Models\BookingPassenger;
use App\Models\ChatCall;
use App\Models\ChatPrivateMessage;
use App\Models\FcmToken;
use App\Models\SmartNotification;
use App\Models\Trip;
use App\Models\TripSchedule;
use App\Models\User;
use App\Services\ApnsLiveActivityService;
use App\Services\ChatCallService;
use App\Services\FcmService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery\MockInterface;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * โทรในแอป (เสียง) ลูกทริป ↔ ทีมงานของรอบ — ChatCallService
 */
class ChatCallTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<int, array{tokens: array, data: array}> */
    private array $dataPushes = [];

    /** @var array<int, array{token: string, payload: array}> */
    private array $voipPushes = [];

    protected function setUp(): void
    {
        parent::setUp();
        Role::findOrCreate('staff');

        config([
            'chat_calls.enabled' => true,
            'chat_calls.agora.app_id' => '970CA35de60c44645bbae8a215061b33',
            'chat_calls.agora.app_certificate' => '5CFd2fd1755d40ecb72977518be15d3b',
            'chat_calls.monthly_cap_thb' => 1000,
        ]);

        $this->dataPushes = [];
        $this->voipPushes = [];
        $this->mock(FcmService::class, function (MockInterface $m) {
            $m->shouldReceive('sendDataToTokens')->andReturnUsing(function ($tokens, $data) {
                $this->dataPushes[] = ['tokens' => array_values((array) $tokens), 'data' => $data];
            });
            $m->shouldReceive('sendToUser', 'sendNotification', 'sendNotifications')->andReturnNull();
        });
        $this->mock(ApnsLiveActivityService::class, function (MockInterface $m) {
            $m->shouldReceive('voip')->andReturnUsing(function ($token, $payload) {
                $this->voipPushes[] = ['token' => $token, 'payload' => $payload];

                return true;
            });
        });
    }

    private function makeSchedule(string $departure = '+1 day'): TripSchedule
    {
        $trip = Trip::create([
            'title' => 'ดอยหลวงเชียงดาว',
            'slug' => 'call-trip-'.uniqid(),
            'type' => 'trekking',
            'location' => 'เชียงใหม่',
            'difficulty' => 'medium',
            'duration_days' => 2,
            'max_participants' => 10,
            'price_per_person' => 2500,
            'status' => 'active',
        ]);

        $date = now('Asia/Bangkok')->modify($departure);

        return TripSchedule::create([
            'trip_id' => $trip->id,
            'departure_date' => $date->toDateString(),
            'return_date' => $date->copy()->addDay()->toDateString(),
            'total_seats' => 10,
            'booked_seats' => 0,
            'transport_type' => 'van',
            'status' => 'open',
        ]);
    }

    private function traveller(TripSchedule $schedule, string $nickname = 'มานี'): User
    {
        $user = User::factory()->create(['nickname' => $nickname]);
        $booking = Booking::create([
            'booking_ref' => Booking::generateRef(),
            'user_id' => $user->id,
            'schedule_id' => $schedule->id,
            'qr_code' => Booking::generateQrCode(),
            'status' => 'confirmed',
            'total_amount' => 2500,
        ]);
        BookingPassenger::create(['booking_id' => $booking->id, 'name' => $nickname]);

        return $user;
    }

    private function staff(TripSchedule $schedule, string $nickname = 'พี่ต้น'): User
    {
        $staff = User::factory()->create(['nickname' => $nickname]);
        $staff->assignRole('staff');
        $schedule->staff()->attach($staff->id, ['assigned_by' => $staff->id]);

        return $staff;
    }

    /** เครื่องที่รับสายในแอปได้ — Android (FCM) หรือ iOS (ต้องมี VoIP token) */
    private function callDevice(User $user, string $platform = 'android'): FcmToken
    {
        return FcmToken::create([
            'user_id' => $user->id,
            'token' => 'fcm-'.uniqid(),
            'platform' => $platform,
            'voip_token' => $platform === 'iOS' ? str_repeat('ab', 32) : null,
            'supports_calls' => true,
            'is_active' => true,
        ]);
    }

    private function ring(User $from, TripSchedule $schedule, User $to)
    {
        return $this->actingAs($from, 'sanctum')
            ->postJson("/api/v1/schedules/{$schedule->id}/chat/calls", ['user_id' => $to->id]);
    }

    public function test_traveller_calls_staff_and_the_staff_phone_rings(): void
    {
        $schedule = $this->makeSchedule();
        $mani = $this->traveller($schedule);
        $staff = $this->staff($schedule);
        $android = $this->callDevice($staff);
        $this->callDevice($staff, 'iOS');

        $data = $this->ring($mani, $schedule, $staff)->assertCreated()->json('data');

        $this->assertSame('ringing', $data['call']['status']);
        $this->assertSame('outgoing', $data['call']['direction']);
        $this->assertSame($staff->id, $data['call']['peer']['id']);
        $this->assertStringStartsWith('007', $data['agora']['token']);
        $this->assertSame($mani->id, $data['agora']['uid']);

        // Android = FCM data, iOS = VoIP push (CallKit)
        $ring = collect($this->dataPushes)->firstWhere('data.type', 'call_incoming');
        $this->assertSame([$android->token], $ring['tokens']);
        $this->assertSame($data['call']['id'], $ring['data']['call_id']);
        $this->assertSame('มานี', $ring['data']['caller_name']);
        $this->assertCount(1, $this->voipPushes);
        $this->assertSame($data['call']['id'], $this->voipPushes[0]['payload']['call_id']);
    }

    public function test_answered_call_is_logged_in_the_private_chat_with_its_length(): void
    {
        // ตรึงนาฬิกา — ไม่งั้นนาฬิกาจริงอาจข้ามวินาทีระหว่างรับสายกับ travel() แรก
        $this->freezeSecond();
        $schedule = $this->makeSchedule();
        $mani = $this->traveller($schedule);
        $staff = $this->staff($schedule);
        $this->callDevice($staff);

        $id = $this->ring($mani, $schedule, $staff)->json('data.call.id');

        $accepted = $this->actingAs($staff, 'sanctum')->postJson("/api/v1/chat/calls/{$id}/accept")
            ->assertOk()->json('data');
        $this->assertSame('active', $accepted['call']['status']);
        $this->assertSame('incoming', $accepted['call']['direction']);
        $this->assertSame($staff->id, $accepted['agora']['uid']);

        // แอปรายงานตัวระหว่างคุย
        foreach ([60, 60, 60] as $seconds) {
            $this->travel($seconds)->seconds();
            $this->actingAs($staff, 'sanctum')->postJson("/api/v1/chat/calls/{$id}/heartbeat")
                ->assertOk()->assertJsonPath('data.call.status', 'active');
        }
        $this->travel(12)->seconds();

        $ended = $this->actingAs($mani, 'sanctum')->postJson("/api/v1/chat/calls/{$id}/hangup")
            ->assertOk()->json('data.call');
        $this->assertSame('ended', $ended['status']);
        $this->assertSame(192, $ended['duration_seconds']);

        $log = ChatPrivateMessage::whereNotNull('call_id')->sole();
        $this->assertSame('📞 โทรด้วยเสียง 3:12', $log->preview());

        $messages = $this->actingAs($mani, 'sanctum')
            ->getJson("/api/v1/schedules/{$schedule->id}/chat/private/messages")
            ->json('data.messages');
        $this->assertSame('ended', $messages[0]['call']['status']);
        $this->assertSame(192, $messages[0]['call']['duration_seconds']);

        // 2 คน × 4 นาที (ปัดขึ้น) = 8 นาทีที่ Agora คิด
        $this->assertSame(8, app(ChatCallService::class)->monthMinutes());
    }

    public function test_unanswered_call_becomes_missed_and_the_callee_is_told(): void
    {
        $schedule = $this->makeSchedule();
        $mani = $this->traveller($schedule);
        $staff = $this->staff($schedule, 'พี่ฝน');
        $this->callDevice($staff);

        $id = $this->ring($mani, $schedule, $staff)->json('data.call.id');

        $this->travel(60)->seconds();
        $this->assertSame(1, app(ChatCallService::class)->expireStale());

        $call = ChatCall::where('uuid', $id)->sole();
        $this->assertSame('missed', $call->status);
        $this->assertSame(0, $call->duration_seconds);

        $notice = SmartNotification::where('user_id', $staff->id)->where('type', 'call_missed')->sole();
        $this->assertSame('📞 สายที่ไม่ได้รับ', $notice->title);
        $this->assertStringContainsString('มานี โทรหาคุณ', $notice->body);

        // เครื่องที่ยังดังอยู่ได้คำสั่งหยุด
        $this->assertNotNull(collect($this->dataPushes)->firstWhere('data.type', 'call_update'));
        $this->assertSame('📞 สายที่ไม่ได้รับ', ChatPrivateMessage::whereNotNull('call_id')->sole()->preview());

        // รับสายที่หมดเวลาไปแล้วไม่ได้
        $this->actingAs($staff, 'sanctum')->postJson("/api/v1/chat/calls/{$id}/accept")->assertStatus(409);
    }

    public function test_callee_declines_and_caller_cancels(): void
    {
        $schedule = $this->makeSchedule();
        $mani = $this->traveller($schedule);
        $staff = $this->staff($schedule);
        $this->callDevice($staff);
        $this->callDevice($mani);

        $first = $this->ring($mani, $schedule, $staff)->json('data.call.id');
        $this->actingAs($staff, 'sanctum')->postJson("/api/v1/chat/calls/{$first}/hangup")
            ->assertOk()->assertJsonPath('data.call.status', 'declined');

        // ทีมงานโทรหาลูกทริปได้ แล้ววางก่อนรับ = ยกเลิก (ลูกทริปได้แจ้งสายที่ไม่ได้รับ)
        $second = $this->ring($staff, $schedule, $mani)->assertCreated()->json('data.call.id');
        $this->actingAs($staff, 'sanctum')->postJson("/api/v1/chat/calls/{$second}/hangup")
            ->assertOk()->assertJsonPath('data.call.status', 'cancelled');
        $this->assertSame(1, SmartNotification::where('user_id', $mani->id)->where('type', 'call_missed')->count());
        $this->assertSame(0, SmartNotification::where('user_id', $staff->id)->where('type', 'call_missed')->count());
    }

    public function test_silent_call_is_closed_at_the_last_heartbeat(): void
    {
        $schedule = $this->makeSchedule();
        $mani = $this->traveller($schedule);
        $staff = $this->staff($schedule);
        $this->callDevice($staff);

        $id = $this->ring($mani, $schedule, $staff)->json('data.call.id');
        $this->actingAs($staff, 'sanctum')->postJson("/api/v1/chat/calls/{$id}/accept")->assertOk();

        $this->travel(40)->seconds();
        $this->actingAs($mani, 'sanctum')->postJson("/api/v1/chat/calls/{$id}/heartbeat")->assertOk();

        // แอปทั้งสองฝั่งตายไป 10 นาที — ไม่คิดนาทีที่สายตายไปแล้ว
        $this->travel(10)->minutes();
        app(ChatCallService::class)->expireStale();

        $call = ChatCall::where('uuid', $id)->sole();
        $this->assertSame('ended', $call->status);
        $this->assertSame('lost', $call->end_reason);
        $this->assertSame(40, $call->duration_seconds);
    }

    public function test_who_may_call_whom(): void
    {
        $schedule = $this->makeSchedule();
        $mani = $this->traveller($schedule, 'มานี');
        $piti = $this->traveller($schedule, 'ปิติ');
        $staff = $this->staff($schedule);
        $outsider = User::factory()->create();
        $this->callDevice($staff);
        $this->callDevice($piti);

        // ลูกค้าโทรหาลูกค้าไม่ได้
        $this->ring($mani, $schedule, $piti)->assertStatus(422)
            ->assertJsonPath('message', 'โทรได้เฉพาะทีมงานของรอบนี้');
        // คนนอกทริปโทรไม่ได้
        $this->ring($outsider, $schedule, $staff)->assertStatus(422);
        // คนนอกดูสายของคนอื่นไม่ได้
        $id = $this->ring($mani, $schedule, $staff)->assertCreated()->json('data.call.id');
        $this->actingAs($outsider, 'sanctum')->getJson("/api/v1/chat/calls/{$id}")->assertNotFound();
        // ปลายทางติดสายอยู่
        $this->ring($piti, $schedule, $staff)->assertStatus(422)
            ->assertJsonPath('message', 'ปลายทางกำลังคุยสายอื่นอยู่ ลองใหม่อีกสักครู่');
    }

    public function test_old_app_cannot_receive_and_the_customer_window_is_enforced(): void
    {
        $farAway = $this->makeSchedule('+10 days');
        $mani = $this->traveller($farAway);
        $staff = $this->staff($farAway);

        // ทีมงานยังไม่มีเครื่องที่รับสายได้
        $this->callDevice($staff)->forceFill(['supports_calls' => false])->save();
        $meta = $this->actingAs($mani, 'sanctum')
            ->getJson("/api/v1/schedules/{$farAway->id}/chat/private/messages")
            ->assertOk()->json('data.calling');
        $this->assertFalse($meta['available']);
        $this->assertSame('window', $meta['reason']);
        $this->assertFalse($meta['callees'][0]['can_receive']);

        // ยังไม่ถึงช่วงโทรของลูกค้า — แต่ทีมงานโทรหาลูกค้าได้
        $this->callDevice($staff);
        $this->ring($mani, $farAway, $staff)->assertStatus(422);
        $this->callDevice($mani, 'iOS');
        $this->ring($staff, $farAway, $mani)->assertCreated();
    }

    public function test_monthly_budget_pauses_calling(): void
    {
        $schedule = $this->makeSchedule();
        $mani = $this->traveller($schedule);
        $staff = $this->staff($schedule);
        $this->callDevice($staff);

        // 1,000 บาท ≈ 28,860 นาที — สายเก่าเดือนนี้ใช้ไปเกินแล้ว
        ChatCall::create([
            'uuid' => 'old-call', 'channel' => 'x', 'schedule_id' => $schedule->id,
            'customer_id' => $mani->id, 'caller_id' => $mani->id, 'callee_id' => $staff->id,
            'status' => 'ended', 'duration_seconds' => 15000 * 60,
        ]);

        $this->assertTrue(app(ChatCallService::class)->budgetReached());
        $this->ring($mani, $schedule, $staff)->assertStatus(422);
        $this->assertSame('budget', $this->actingAs($mani, 'sanctum')
            ->getJson("/api/v1/schedules/{$schedule->id}/chat/private/messages")
            ->json('data.calling.reason'));
    }

    public function test_calling_is_off_without_agora_keys(): void
    {
        config(['chat_calls.agora.app_id' => null]);
        $schedule = $this->makeSchedule();
        $mani = $this->traveller($schedule);
        $staff = $this->staff($schedule);
        $this->callDevice($staff);

        $this->ring($mani, $schedule, $staff)->assertStatus(422);
        $this->assertSame(0, ChatCall::count());
    }

    public function test_push_token_records_call_support_and_voip_token(): void
    {
        $user = User::factory()->create();
        $voip = str_repeat('cd', 32);

        $this->actingAs($user, 'sanctum')->postJson('/api/v1/notifications/push-token', [
            'token' => 'fcm-ios-1',
            'platform' => 'iOS',
            'supports_calls' => true,
            'voip_token' => $voip,
        ])->assertOk();

        $token = FcmToken::where('token', 'fcm-ios-1')->sole();
        $this->assertTrue($token->supports_calls);
        $this->assertSame($voip, $token->voip_token);

        // ค่าเพี้ยนทิ้งเฉพาะ VoIP token — FCM token ยังบันทึกได้
        $this->actingAs($user, 'sanctum')->postJson('/api/v1/notifications/push-token', [
            'token' => 'fcm-ios-2',
            'platform' => 'iOS',
            'voip_token' => 'not hex!',
        ])->assertOk();
        $this->assertNull(FcmToken::where('token', 'fcm-ios-2')->sole()->voip_token);
        $this->assertFalse(FcmToken::where('token', 'fcm-ios-2')->sole()->supports_calls);
    }

    /** ผู้โดยสารทุกคนในหน้ารายชื่อของสตาฟ (manifest แบบแยกจุดรับ) — key = ชื่อ */
    private function manifestPassengers(User $viewer, TripSchedule $schedule): array
    {
        $groups = $this->actingAs($viewer, 'sanctum')
            ->getJson("/api/v1/driver/schedules/{$schedule->id}/manifest")
            ->assertOk()
            ->json('data.pickup_groups');

        return collect($groups)->flatMap(fn ($g) => $g['passengers'])->keyBy('name')->all();
    }

    public function test_staff_manifest_says_whom_to_call_in_the_app_for_each_passenger(): void
    {
        $schedule = $this->makeSchedule();
        $staff = $this->staff($schedule);
        $owner = $this->traveller($schedule, 'มานี');
        $this->callDevice($owner);

        // มานีจองให้ปิติด้วย ปิติรับที่นั่งเข้าบัญชีตัวเองแล้ว (แอปเก่า รับสายไม่ได้)
        $booking = Booking::where('user_id', $owner->id)->first();
        $piti = User::factory()->create(['nickname' => 'ปิติ']);
        $pitiSeat = BookingPassenger::create(['booking_id' => $booking->id, 'name' => 'ปิติ']);
        BookingMember::create([
            'booking_id' => $booking->id,
            'user_id' => $piti->id,
            'passenger_id' => $pitiSeat->id,
            'role' => 'member',
            'status' => BookingMember::STATUS_ACTIVE,
        ]);
        // เพื่อนที่ไม่มีแอป — โทรหาคนจอง
        BookingPassenger::create(['booking_id' => $booking->id, 'name' => 'ชูใจ']);

        $rows = $this->manifestPassengers($staff, $schedule);

        $this->assertSame(
            ['user_id' => $owner->id, 'name' => 'มานี', 'is_owner' => true, 'can_receive' => true],
            $rows['มานี']['in_app_call'],
        );
        $this->assertSame($piti->id, $rows['ปิติ']['in_app_call']['user_id']);
        $this->assertFalse($rows['ปิติ']['in_app_call']['is_owner']);
        $this->assertFalse($rows['ปิติ']['in_app_call']['can_receive']);
        $this->assertSame($owner->id, $rows['ชูใจ']['in_app_call']['user_id']);

        // สตาฟโทรหาลูกทริปที่ยังไม่เคยทักแชทส่วนตัวได้ — เธรดเกิดตอนบันทึกการโทร
        $this->ring($staff, $schedule, $owner)->assertCreated();
    }

    public function test_manifest_has_no_in_app_call_when_calling_is_off(): void
    {
        config(['chat_calls.agora.app_id' => null]);
        $schedule = $this->makeSchedule();
        $staff = $this->staff($schedule);
        $this->callDevice($this->traveller($schedule, 'มานี'));

        $this->assertNull($this->manifestPassengers($staff, $schedule)['มานี']['in_app_call']);
    }

    /** @return array<string, array<string, mixed>> สมาชิกในห้องแชทรวม key = ชื่อเล่น */
    private function roomMembers(User $viewer, TripSchedule $schedule): array
    {
        return collect($this->actingAs($viewer, 'sanctum')
            ->getJson("/api/v1/schedules/{$schedule->id}/chat/room")
            ->assertOk()
            ->json('data.members'))->keyBy('nickname')->all();
    }

    public function test_room_members_show_who_can_be_called_in_the_app(): void
    {
        $schedule = $this->makeSchedule();
        $staff = $this->staff($schedule);
        $this->callDevice($staff);
        $mani = $this->traveller($schedule, 'มานี');
        $this->callDevice($mani);
        $this->traveller($schedule, 'ปิติ'); // แอปเก่า

        // ลูกทริปโทรได้เฉพาะทีมงาน — ลูกทริปด้วยกันไม่มีปุ่ม
        $seenByMani = $this->roomMembers($mani, $schedule);
        $this->assertTrue($seenByMani['พี่ต้น']['in_app_call']['can_receive']);
        $this->assertNull($seenByMani['ปิติ']['in_app_call']);
        $this->assertNull($seenByMani['มานี']['in_app_call']);

        // ทีมงานโทรหาลูกทริปได้ทุกคน
        $seenByStaff = $this->roomMembers($staff, $schedule);
        $this->assertTrue($seenByStaff['มานี']['in_app_call']['can_receive']);
        $this->assertFalse($seenByStaff['ปิติ']['in_app_call']['can_receive']);

        $room = $this->actingAs($mani, 'sanctum')
            ->getJson("/api/v1/schedules/{$schedule->id}/chat/room")->json('data.in_app_call');
        $this->assertTrue($room['available']);
    }

    public function test_room_has_no_call_buttons_when_calling_is_off_and_tells_why_outside_the_window(): void
    {
        $schedule = $this->makeSchedule('+10 days');
        $staff = $this->staff($schedule);
        $mani = $this->traveller($schedule, 'มานี');

        $room = $this->actingAs($mani, 'sanctum')
            ->getJson("/api/v1/schedules/{$schedule->id}/chat/room")->json('data');
        $this->assertFalse($room['in_app_call']['available']);
        $this->assertSame('window', $room['in_app_call']['reason']);
        // ทีมงานไม่ติดช่วงเวลา
        $this->assertTrue($this->actingAs($staff, 'sanctum')
            ->getJson("/api/v1/schedules/{$schedule->id}/chat/room")->json('data.in_app_call.available'));

        config(['chat_calls.agora.app_id' => null]);
        $room = $this->actingAs($mani, 'sanctum')
            ->getJson("/api/v1/schedules/{$schedule->id}/chat/room")->json('data');
        $this->assertNull($room['in_app_call']);
        $this->assertNull(collect($room['members'])->firstWhere('nickname', 'พี่ต้น')['in_app_call']);
    }

    private function ringTeam(User $from, TripSchedule $schedule)
    {
        return $this->actingAs($from, 'sanctum')
            ->postJson("/api/v1/schedules/{$schedule->id}/chat/calls", ['team' => true]);
    }

    public function test_team_call_rings_every_staff_and_the_first_to_answer_takes_it(): void
    {
        $schedule = $this->makeSchedule();
        $mani = $this->traveller($schedule);
        $ton = $this->staff($schedule, 'พี่ต้น');
        $fon = $this->staff($schedule, 'พี่ฝน');
        $old = $this->staff($schedule, 'พี่เก่า'); // แอปเก่า — ไม่ดัง
        $tonPhone = $this->callDevice($ton);
        $fonPhone = $this->callDevice($fon);

        $data = $this->ringTeam($mani, $schedule)->assertCreated()->json('data');
        $this->assertTrue($data['call']['team']);
        $this->assertSame('ทีมงานของรอบ', $data['call']['peer']['nickname']);
        $id = $data['call']['id'];

        $rings = collect($this->dataPushes)->where('data.type', 'call_incoming');
        $this->assertEqualsCanonicalizing(
            [$tonPhone->token, $fonPhone->token],
            $rings->flatMap(fn ($p) => $p['tokens'])->all(),
        );
        $this->assertSame('1', $rings->first()['data']['team']);
        $this->assertSame([$ton->id, $fon->id], ChatCall::sole()->ring_user_ids);

        // พี่ฝนรับก่อน — พี่ต้นรับซ้ำไม่ได้ และเครื่องพี่ต้นถูกสั่งหยุดดัง
        $this->actingAs($fon, 'sanctum')->postJson("/api/v1/chat/calls/{$id}/accept")->assertOk();
        $this->actingAs($ton, 'sanctum')->postJson("/api/v1/chat/calls/{$id}/accept")
            ->assertStatus(409)->assertJsonPath('message', 'ทีมงานคนอื่นรับสายนี้ไปแล้ว');

        $stop = collect($this->dataPushes)->where('data.type', 'call_update')->last();
        $this->assertSame([$tonPhone->token], $stop['tokens']);
        $this->assertSame('answered_elsewhere', $stop['data']['status']);

        $this->assertSame($fon->id, ChatCall::sole()->callee_id);
        $seenByMani = $this->actingAs($mani, 'sanctum')->getJson("/api/v1/chat/calls/{$id}")->json('data.call');
        $this->assertSame('พี่ฝน', $seenByMani['peer']['nickname']);
        $this->assertTrue($this->actingAs($ton, 'sanctum')->getJson("/api/v1/chat/calls/{$id}")->json('data.call.answered_elsewhere'));

        // พี่ต้นวางไม่ได้ (ไม่ได้อยู่ในสายแล้ว) — สายยังคุยต่อ
        $this->actingAs($ton, 'sanctum')->postJson("/api/v1/chat/calls/{$id}/hangup")->assertOk();
        $this->assertSame('active', ChatCall::sole()->status);
        $this->assertNotContains($old->id, ChatCall::sole()->ring_user_ids);
    }

    public function test_team_call_ends_as_declined_only_when_everyone_declines(): void
    {
        $schedule = $this->makeSchedule();
        $mani = $this->traveller($schedule);
        $ton = $this->staff($schedule, 'พี่ต้น');
        $fon = $this->staff($schedule, 'พี่ฝน');
        $this->callDevice($ton);
        $this->callDevice($fon);

        $id = $this->ringTeam($mani, $schedule)->json('data.call.id');

        $this->actingAs($ton, 'sanctum')->postJson("/api/v1/chat/calls/{$id}/hangup")->assertOk();
        $this->assertSame('ringing', ChatCall::sole()->status);

        $this->actingAs($fon, 'sanctum')->postJson("/api/v1/chat/calls/{$id}/hangup")->assertOk();
        $this->assertSame('declined', ChatCall::sole()->status);
    }

    public function test_unanswered_team_call_tells_every_staff_who_was_rung(): void
    {
        $schedule = $this->makeSchedule();
        $mani = $this->traveller($schedule);
        $ton = $this->staff($schedule, 'พี่ต้น');
        $fon = $this->staff($schedule, 'พี่ฝน');
        $this->callDevice($ton);
        $this->callDevice($fon);

        $this->ringTeam($mani, $schedule)->assertCreated();
        $this->travel(60)->seconds();
        app(ChatCallService::class)->expireStale();

        $this->assertSame('missed', ChatCall::sole()->status);
        $notified = SmartNotification::where('type', 'call_missed')->pluck('user_id')->map(fn ($id) => (int) $id)->all();
        $this->assertEqualsCanonicalizing([$ton->id, $fon->id], $notified);
        $this->assertStringContainsString('โทรหาทีมงาน', SmartNotification::where('type', 'call_missed')->first()->body);
    }

    public function test_who_may_ring_the_whole_team(): void
    {
        $schedule = $this->makeSchedule();
        $mani = $this->traveller($schedule);
        $ton = $this->staff($schedule, 'พี่ต้น');

        // ทีมงานไม่มีใครรับสายในแอปได้
        $this->ringTeam($mani, $schedule)->assertStatus(422);

        $this->callDevice($ton);
        // ทีมงานใช้ "โทรหาทีมงาน" ไม่ได้
        $this->ringTeam($ton, $schedule)->assertStatus(422)
            ->assertJsonPath('message', 'โทรหาทีมงานทั้งหมดได้เฉพาะลูกทริปของรอบนี้');
        $this->ringTeam($mani, $schedule)->assertCreated();
    }

    public function test_private_chat_offers_team_call_and_fallback_phones(): void
    {
        $schedule = $this->makeSchedule();
        $mani = $this->traveller($schedule);
        $mani->forceFill(['phone' => '0899999999'])->save();
        $ton = $this->staff($schedule, 'พี่ต้น');
        $ton->forceFill(['phone' => '0811111111'])->save();
        $fon = $this->staff($schedule, 'พี่ฝน');
        $this->callDevice($ton);

        $calling = $this->actingAs($mani, 'sanctum')
            ->getJson("/api/v1/schedules/{$schedule->id}/chat/private/messages")
            ->json('data.calling');
        $this->assertFalse($calling['team_call']); // รับได้คนเดียว — ไม่ต้องมีปุ่มรวม
        $this->assertSame('0811111111', collect($calling['callees'])->firstWhere('id', $ton->id)['phone']);

        $this->callDevice($fon);
        $this->assertTrue($this->actingAs($mani, 'sanctum')
            ->getJson("/api/v1/schedules/{$schedule->id}/chat/private/messages")
            ->json('data.calling.team_call'));

        // ทีมงานเห็นเบอร์ลูกทริปเป็นเบอร์สำรองของสาย
        $this->callDevice($mani);
        $call = $this->ring($ton, $schedule, $mani)->json('data.call');
        $this->assertSame('0899999999', $call['fallback_phone']);
    }

    public function test_admin_sees_this_months_call_usage(): void
    {
        Role::findOrCreate('admin');
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $schedule = $this->makeSchedule();
        $mani = $this->traveller($schedule);
        $ton = $this->staff($schedule);
        $this->callDevice($ton);

        $id = $this->ring($mani, $schedule, $ton)->json('data.call.id');
        $this->actingAs($ton, 'sanctum')->postJson("/api/v1/chat/calls/{$id}/accept");
        $this->travel(50)->seconds();
        $this->actingAs($ton, 'sanctum')->postJson("/api/v1/chat/calls/{$id}/heartbeat");
        $this->travel(40)->seconds();
        $this->actingAs($mani, 'sanctum')->postJson("/api/v1/chat/calls/{$id}/hangup");
        $this->ring($mani, $schedule, $ton); // สายที่สองไม่มีคนรับ
        $this->travel(60)->seconds();
        app(ChatCallService::class)->expireStale();

        $usage = $this->actingAs($admin, 'sanctum')->getJson('/api/v1/admin/support/call-usage')
            ->assertOk()->json('data');

        $this->assertSame(2, $usage['calls']);
        $this->assertSame(1, $usage['answered']);
        $this->assertSame(1, $usage['missed']);
        $this->assertSame(4, $usage['billable_minutes']); // 90 วิ → 2 นาที × 2 คน
        $this->assertSame($schedule->id, $usage['top_schedules'][0]['schedule_id']);
        $this->assertCount(6, $usage['months']);

        $this->actingAs($mani, 'sanctum')->getJson('/api/v1/admin/support/call-usage')->assertForbidden();
    }
}
