# บรีฟสตาฟ ช่วงที่ 1 Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** สตาฟเปิดบรีฟของรอบได้จากแจ้งเตือน 18:00 น. หรือแท็บ "งานสตาฟ" ใช้ได้ตอนไม่มีสัญญาณ และเห็นบทเรียนที่แอดมินใส่ไว้

**Architecture:** `StaffBriefService` รวบรวมข้อมูลสดจาก service ที่มีอยู่แล้ว โดยไม่เก็บบรีฟลงฐานข้อมูล แอปเก็บคำตอบล่าสุดไว้ในแคชของบัญชี บทเรียนอยู่ในตาราง `trip_lessons` ซึ่งผูกกับทริป

**Tech Stack:** Laravel (PHP 8.3), Flutter + Provider, Vue 3

**Spec:** `docs/superpowers/specs/2026-12-27-staff-brief-lessons-design.md`

ช่วงที่ 2 (รายงานหลังทริป) และช่วงที่ 3 (AI) มีแผนแยก ช่วงนี้ไม่มีการเรียก AI

## Global Constraints

- บรีฟเปิดได้ตั้งแต่ 7 วันก่อนเดินทางจนถึงวันกลับ เฉพาะสตาฟที่ยังรับผิดชอบรอบ แอดมิน และ operator
- จำนวนคนไม่รวมคนที่แจ้งว่าไปไม่ได้ เว้นแต่เช็คอินแล้ว
- บทเรียนยาวไม่เกิน 200 ตัวอักษร หมวด `pickup|route|stay|food|other` บรีฟแสดงไม่เกิน 5 ข้อ
- ใช้แจ้งเตือน 18:00 น. เดิม ห้ามเพิ่มแจ้งเตือนใหม่
- หน้าใหม่ในแอปใช้ข้อความจาก ARB ครบ th/en/zh หน้าแอดมินเป็นภาษาไทยล้วน
- UI ใช้ widget จาก `staff_ui.dart` ไม่มีสีไล่เฉดและไม่มีเงา
- ห้ามใช้ชื่อ `TripBrief*` เพราะเป็นบรีฟของลูกค้า
- `luilaykhao-app/` เป็น git repo แยก ห้ามรัน `dart format` กับทั้งโฟลเดอร์
- ไม่ commit หรือ push จนกว่าเจ้าของสั่ง แต่ละงานจบที่เทสต์ผ่าน

## Review Focus

1. **เปิดแอปใหม่ตอนไม่มีสัญญาณ:** ตอนนี้แอปไม่ได้เก็บรายการรอบของสตาฟไว้ แท็บจึงว่างและเข้าบรีฟไม่ได้ ต้องยังเห็นรอบและเปิดบรีฟได้ (Task 5, 7)
2. **สตาฟถูกนำออกจากรอบ:** บรีฟที่เก็บไว้มีข้อมูลสุขภาพ ต้องถูกลบ ไม่ใช่แสดงจากแคช (Task 5)
3. **รอบที่ไม่ได้ตั้งเวลารถออก:** ต้องไม่แสดง "00:00" (Task 3)
4. **ลูกค้ากรอก "ไม่มี" หรือ "-" ในช่องแพ้อาหาร:** ต้องไม่ถูกนับเป็นคนที่ต้องระวัง (Task 1, 3)
5. **กลับจากทริปหนึ่งแล้วพรุ่งนี้ออกอีกทริป:** ต้องเห็นบรีฟของทั้งสองรอบ (Task 7)

## โครงสร้างไฟล์

| ไฟล์ | หน้าที่ |
|---|---|
| `app/Support/CareNote.php` | ตัดสินว่าข้อความสุขภาพมีเนื้อหาจริงหรือไม่ |
| `app/Models/TripLesson.php` + migration | บทเรียนของทริป |
| `app/Http/Controllers/Api/V1/AdminTripLessonController.php` | แอดมินเพิ่ม แก้ ปักหมุด ซ่อน |
| `app/Services/StaffBriefService.php` | รวบรวมข้อมูลบรีฟ |
| `app/Http/Controllers/Api/V1/StaffBriefController.php` | ตรวจสิทธิ์และช่วงเวลา |
| `resources/js/components/AdminTripLessonsPanel.vue` | แท็บ "บทเรียน" |
| `luilaykhao-app/lib/screens/staff_brief_screen.dart` | หน้าบรีฟ |
| `luilaykhao-app/lib/widgets/staff_brief_card.dart` | การ์ดทางเข้าในแท็บงานสตาฟ |

---

### Task 1: นับคนที่ต้องระวังให้ถูก

**Files:**
- Create: `app/Support/CareNote.php`
- Modify: `app/Http/Controllers/Api/V1/DriverController.php:1000-1006`
- Test: `tests/Unit/CareNoteTest.php`, `tests/Feature/ManifestCareAlertsTest.php`

**Interfaces:**
- Produces: `CareNote::clean(?string $text): ?string` คืนข้อความที่ trim แล้ว หรือ null เมื่อไม่มีเนื้อหา
- Produces: `CareNote::needsCare(BookingPassenger $p): bool` จริงเมื่อมีแพ้ มีโรคประจำตัว หรือ `halal_food`

- [ ] **Step 1: เขียนเทสต์ที่ยังไม่ผ่าน**

```php
#[DataProvider('emptyNotes')]
public function test_no_allergy_answers_are_empty(?string $text): void
{
    $this->assertNull(CareNote::clean($text));
}

public static function emptyNotes(): array
{
    return array_map(fn ($t) => [$t], [
        null, '', '  ', '-', '–', '—', 'ไม่มี', ' ไม่มี ', 'ไม่มีค่ะ', 'ไม่มีครับ',
        'ไม่แพ้', 'ไม่มีโรคประจำตัว', 'None', 'no', 'N/A', '没有', '无',
    ]);
}

public function test_real_notes_are_kept(): void
{
    $this->assertSame('กุ้ง', CareNote::clean(' กุ้ง '));
    $this->assertSame('ไม่มีถั่วในอาหาร', CareNote::clean('ไม่มีถั่วในอาหาร'));
    $this->assertSame('ไม่แพ้อาหาร แต่แพ้ยาเพนิซิลลิน', CareNote::clean('ไม่แพ้อาหาร แต่แพ้ยาเพนิซิลลิน'));
}
```

`ManifestCareAlertsTest::test_only_travellers_with_real_notes_are_counted`: รอบที่มีผู้เดินทาง 4 คน ได้แก่ `allergies='กุ้ง'`, `allergies='ไม่มี'`, `halal_food=true` และ `allergies='ถั่ว'` ที่มี `not_going_at` และยังไม่เช็คอิน เรียก `GET /api/v1/driver/schedules/{id}/manifest` แล้ว `care_alerts` ต้องเท่ากับ 2 ใช้ helper ตามแบบ `StaffMySchedulesTest::makeSchedule/makeBooking`

- [ ] **Step 2: รันให้เห็นว่าไม่ผ่าน:** `php artisan test --filter 'CareNoteTest|ManifestCareAlertsTest'`
- [ ] **Step 3: เขียน `CareNote`** เทียบแบบตรงทั้งข้อความเท่านั้น หลัง trim ทำตัวพิมพ์เล็ก และตัดคำลงท้าย `ครับ|ค่ะ|คะ` ห้ามใช้การค้นหาบางส่วน เพราะจะทำให้ข้อมูลแพ้จริงหาย
- [ ] **Step 4: ให้ `care_alerts` ใช้ `CareNote::needsCare()`** และข้ามคนที่ `not_going_at !== null && checked_in_at === null` ข้อความดิบในรายชื่อยังส่งเหมือนเดิม
- [ ] **Step 5: รันคำสั่งใน Step 2 ให้ผ่าน**

### Task 2: บทเรียนของทริปและ API แอดมิน

**Files:**
- Create: `database/migrations/2027_01_12_100000_create_trip_lessons_table.php`, `app/Models/TripLesson.php`, `app/Http/Controllers/Api/V1/AdminTripLessonController.php`
- Modify: `routes/api.php` ต่อจาก `trips/{id}/review-summary` (ราวบรรทัด 1747)
- Test: `tests/Feature/TripLessonTest.php`

**Interfaces:**
- Produces: `TripLesson::CATEGORIES = ['pickup','route','stay','food','other']`, `TripLesson::BRIEF_LIMIT = 5`
- Produces: `TripLesson::forBrief(int $tripId): Collection<int, TripLesson>`
- Produces: `GET|POST admin/trips/{id}/lessons`, `PUT admin/trip-lessons/{id}` แถวละ `{id, category, body, is_pinned, is_hidden, confirmed_on, created_by_name}`

คอลัมน์: `trip_id` (cascade), `category` string 20, `body` string 200, `is_pinned` และ `is_hidden` bool default false, `last_confirmed_at` datetime, `created_by_id` nullable (nullOnDelete), timestamps และ index `(trip_id, is_hidden)`

- [ ] **Step 1: เขียนเทสต์ที่ยังไม่ผ่าน**

```php
public function test_brief_lessons_put_pinned_first_then_latest_confirmed_and_stop_at_five(): void
{
    $old = $this->lesson(['is_pinned' => true, 'last_confirmed_at' => now()->subYear()]);
    $hidden = $this->lesson(['is_hidden' => true]);
    $rest = collect(range(1, 6))->map(fn ($d) => $this->lesson(['last_confirmed_at' => now()->subDays($d)]));

    $ids = TripLesson::forBrief($this->trip->id)->pluck('id')->all();

    $this->assertSame([$old->id, ...$rest->take(4)->pluck('id')], $ids);
    $this->assertNotContains($hidden->id, $ids);
}
```

เทสต์อื่นในไฟล์เดียวกัน:
- `test_admin_adds_a_lesson`: ได้ 201 และ `last_confirmed_at` เป็นเวลาปัจจุบัน
- `test_body_over_200_characters_is_refused`: ข้อความไทย 201 ตัวอักษรได้ 422 และ 200 ตัวอักษรผ่าน
- `test_unknown_category_is_refused`: ได้ 422
- `test_pinning_keeps_the_confirmed_date_but_editing_the_text_renews_it`
- `test_staff_and_customers_cannot_open_admin_lessons`: ได้ 403

- [ ] **Step 2: รันให้เห็นว่าไม่ผ่าน:** `php artisan test --filter TripLessonTest`
- [ ] **Step 3: เขียน migration, model, controller และ route** ใช้ trait `ApiResponse` สิทธิ์มาจากกลุ่ม `role:admin|operator` ไม่มีปุ่มลบ เพราะแบบกำหนดให้ซ่อน
- [ ] **Step 4: รันคำสั่งใน Step 2 ให้ผ่าน** แล้วรัน `php artisan migrate` กับ MySQL ในเครื่อง

### Task 3: API บรีฟ

**Files:**
- Create: `app/Services/StaffBriefService.php`, `app/Http/Controllers/Api/V1/StaffBriefController.php`
- Modify: `routes/api.php` ต่อจากบรรทัด 875
- Test: `tests/Feature/StaffBriefTest.php`

**Interfaces:**
- Consumes: `CareNote` (Task 1), `TripLesson::forBrief()` (Task 2)
- Consumes: `TripRosterService::travelling`, `StaffTodoService::forSchedule`, `WeatherService::attach`, `TripSchedule::waterTally`, `StaffPermitService::statusFor`, `HolidayRushService::forSchedule/noteFor`, `ChatBirthdayService::forSchedule`, `ConvoyService::customerCard`, `ChatTranslationService::roomLanguages`
- Produces: `StaffBriefService::isOpen(TripSchedule $s): bool`, `StaffBriefService::build(TripSchedule $s, User $viewer): array`
- Produces: `GET staff/schedules/{id}/brief` ตอบใน `data`:

```
schedule_id, trip_title, departure_date, return_date, depart_time|null, first_pickup_time|null,
is_flight, generated_at, people,
care      {total, allergies[{text,count}], health[{text,count}], halal}
todo      {outstanding, rentals, shopping, fees} | null
weather   WeatherForecast::toPayload() | null
water     {total_bottles, sizes_line, refill_label} | null
permit    {form_name, deadline_label, overdue} | null
rush_note string | null
foreign   {count, nationalities[{code,label,count}], languages[]} | null
birthdays [{name, date}]
convoy    {position, total} | null
lessons   [{id, category, body, is_pinned, confirmed_on}]
```

- [ ] **Step 1: เขียนเทสต์ที่ยังไม่ผ่าน**

```php
public function test_numbers_match_the_round_list_and_the_manifest(): void
{
    // 4 คน: แพ้ 'กุ้ง' สองคน, 'ไม่มี' หนึ่งคน, 'ถั่ว' แต่แจ้งว่าไม่ไปหนึ่งคน
    $brief = $this->brief()->assertOk()->json('data');
    $row = $this->getJson('/api/v1/staff/schedules/my')->json('data.schedules.0');
    $manifest = $this->getJson("/api/v1/driver/schedules/{$this->schedule->id}/manifest")->json('data');

    $this->assertSame(3, $brief['people']);
    $this->assertSame($row['total_confirmed'] - $row['not_going_count'], $brief['people']);
    $this->assertSame([['text' => 'กุ้ง', 'count' => 2]], $brief['care']['allergies']);
    $this->assertSame($manifest['care_alerts'], $brief['care']['total']);
    $this->assertSame($row['todo']['outstanding'], $brief['todo']['outstanding']);
}

public function test_a_round_without_a_departure_time_never_shows_midnight(): void
{
    $this->schedule->update(['departs_at' => null]);
    $this->assertNull($this->brief()->json('data.depart_time'));
}
```

เทสต์อื่น:
- `test_window`: 8 วันก่อนได้ 422, 7 วันก่อนได้ 200, วันกลับได้ 200, วันถัดจากวันกลับได้ 422 และรอบที่ยกเลิกได้ 422
- `test_access`: สตาฟของรอบ แอดมิน และ operator ได้ 200 ส่วนสตาฟรอบอื่น สตาฟที่ `released_at` มีค่า และลูกค้าได้ 403 รอบที่ไม่มีอยู่ได้ 404
- `test_first_pickup_ignores_points_nobody_uses`: จุด 04:00 ไม่มีคน จุด 05:00 มีคน ต้องได้ `05:00`
- `test_empty_round`: ไม่มีผู้เดินทาง ได้ 200, `people` เป็น 0 และ `foreign` เป็น null
- `test_optional_parts_are_null_when_not_set`: ทริปไม่มีพิกัด น้ำ หรือฟอร์มอุทยาน
- `test_foreign_travellers`: `US` สองคน `TH` หนึ่งคน และ null หนึ่งคน ต้องได้ `count` เป็น 2
- `test_lessons_of_the_same_trip_only`

- [ ] **Step 2: รันให้เห็นว่าไม่ผ่าน:** `php artisan test --filter StaffBriefTest`
- [ ] **Step 3: เขียน service** ตามกติกานี้
  - ช่วงเวลานับตามวันไทย เริ่มจากวันที่มาก่อนระหว่าง `effectiveDepartureDate()` กับ `departure_date`
  - ข้อความสุขภาพรวมกันเมื่อเหมือนกันหลัง `CareNote::clean()` และทำตัวพิมพ์เล็ก แสดงตามข้อความแรก
  - `first_pickup_time` คือค่าน้อยสุดของ `pickupAt()` จากจุดที่มีคนขึ้น ถ้าไม่มีให้เป็น null
  - `permit` มีค่าเฉพาะเมื่อผู้เปิดเป็นสตาฟของรอบ ฟอร์มยังเปิด และยังไม่เซ็น
  - `languages` ตัด `th` ออก ส่วน `foreign` เป็น null เมื่อไม่มีคนต่างชาติ
  - แต่ละส่วนเสริม (อากาศ น้ำ วันหยุด วันเกิด หลายคัน) พังแล้วให้เป็น null หรือว่าง พร้อม log ห้ามทำให้บรีฟทั้งหน้าพัง ส่วน `people` กับ `care` พังให้ตอบ error
- [ ] **Step 4: เขียน controller และ route** `Route::get('staff/schedules/{id}/brief', ...)->whereNumber('id')`
- [ ] **Step 5: รันคำสั่งใน Step 2 ให้ผ่าน**

### Task 4: แจ้งเตือน 18:00 น. ส่งถูกคน

**Files:**
- Modify: `app/Jobs/SendStaffShiftRemindersJob.php`
- Test: `tests/Feature/StaffAssignmentNotificationTest.php`

- [ ] **Step 1: เขียนเทสต์ที่ยังไม่ผ่าน** `test_shift_reminder_skips_released_staff_and_carries_the_trip_title`: รอบพรุ่งนี้มีสตาฟสองคน คนหนึ่งมี `released_at` หลังรัน job ต้องมี `staff_shift_reminder` เฉพาะของคนที่ยังอยู่ และ `data.trip_title` ตรงกับชื่อทริป
- [ ] **Step 2: รันให้เห็นว่าไม่ผ่าน:** `php artisan test --filter 'StaffAssignmentNotificationTest|ReminderTimezoneTest'`
- [ ] **Step 3: เปลี่ยน `staff` เป็น `activeStaff`** และเพิ่ม `trip_title` ใน data ข้อความแจ้งเตือนคงเดิม เพราะแอปรุ่นเก่ายังเปิดบรีฟไม่ได้
- [ ] **Step 4: รันคำสั่งใน Step 2 ให้ผ่าน**

### Task 5: ข้อมูลบรีฟและแคชในแอป

**Files (ใน `luilaykhao-app/`):**
- Modify: `lib/config/api_endpoints.dart` (หลัง `staffFees`), `lib/providers/app_provider.dart`, `lib/services/offline_cache.dart:38-55`, `lib/services/staff_trip_pack.dart:73-103`
- Test: `test/providers/staff_brief_cache_test.dart`

**Interfaces:**
- Produces: `ApiEndpoints.staffBrief(int scheduleId)`
- Produces: `AppProvider.loadStaffBrief(int id)` และ `cachedStaffBrief(int id)` คืน record `({Map<String, dynamic> data, bool fromCache, DateTime? savedAt})` ตัวหลังเป็น nullable
- คีย์แคช: `staff_brief.<id>` เก็บ `{saved_at, brief}` และ `staff_schedules` เก็บคำตอบของ `staff/schedules/my`

- [ ] **Step 1: เขียนเทสต์ที่ยังไม่ผ่าน** ใช้ `http.runWithClient` กับ `MockClient`
  - `ไม่มีสัญญาณ คืนบรีฟที่เก็บไว้พร้อมเวลา`: โหลดสำเร็จหนึ่งครั้ง แล้ว client โยน `SocketException` ต้องได้ `fromCache == true` และ `savedAt != null`
  - `ถูกนำออกจากรอบ ลบบรีฟในเครื่อง`: วนสถานะ 403, 404, 422 ต้องโยน `ApiException` และ `cachedStaffBrief(1) == null`
  - `เซิร์ฟเวอร์ล่ม 500 ยังใช้แคชได้`
  - `เปิดแอปใหม่ตอนไม่มีสัญญาณ ยังเห็นรอบงาน`: โหลดรอบแล้วสร้าง `AppProvider` ใหม่ที่ผู้ใช้คนเดิมล็อกอินอยู่และ client โยน error หลัง boot `staffSchedules` ต้องไม่ว่าง
  - `ออกจากระบบแล้วไม่เหลือบรีฟและรอบงาน`
- [ ] **Step 2: รันให้เห็นว่าไม่ผ่าน:** `flutter test test/providers/staff_brief_cache_test.dart`
- [ ] **Step 3: เขียนโค้ด** ใช้ `writeAccount` เพื่อให้ถูกลบเมื่อออกจากระบบ เพิ่ม `'staff_brief.': 6` ใน `_boundedPrefixes` เก็บ `staff_schedules` ทั้งใน `loadStaffSchedules()` และทาง boot แล้วกู้คืนตอน boot เฉพาะผู้ใช้ที่มี role staff
- [ ] **Step 4: เพิ่มบรีฟใน `StaffTripPack.packOne`** เป็นอีกส่วนที่นับใน `parts` และส่วนอื่นยังทำงานเมื่อบรีฟโหลดไม่ได้
- [ ] **Step 5: รัน** `flutter test test/providers/staff_brief_cache_test.dart test/services/staff_trip_pack_test.dart` ให้ผ่าน

### Task 6: หน้าบรีฟและทางเข้าจากแจ้งเตือน

**Files (ใน `luilaykhao-app/`):**
- Create: `lib/screens/staff_brief_screen.dart`
- Modify: `lib/services/notification_navigator.dart:522-527,1069-1078`, `lib/l10n/app_{th,en,zh}.arb`
- Test: `test/screens/staff_brief_screen_test.dart`

**Interfaces:**
- Consumes: `loadStaffBrief`, `cachedStaffBrief` (Task 5)
- Produces: `StaffBriefScreen({required int scheduleId, String title = ''})`

ลำดับบนหน้า: แถบออฟไลน์ (เมื่อมี), หัว (วัน จำนวนคน เวลารถออก จุดรับแรก ลำดับคัน), ต้องระวัง, ต้องทำ, อากาศ, น้ำดื่ม, แถวเสริมที่มีค่า, บทเรียนจากรอบก่อน

- [ ] **Step 1: เขียนเทสต์ที่ยังไม่ผ่าน** ใช้ `_FakeApp extends AppProvider` ตามแบบ `staff_manifest_pickup_wait_test.dart` และ `loadAppFonts()`
  - `แสดงจำนวนคน เวลา และคนที่ต้องระวัง`: พบ `12 คน`, `05:30`, `กุ้ง 2 คน`
  - `ส่วนที่เป็น null ไม่ขึ้น`: ไม่พบหัวข้ออากาศ น้ำดื่ม และฟอร์มอุทยาน
  - `ไม่มีเวลารถออก บอกว่ายังไม่ระบุเวลา`: ไม่พบ `00:00`
  - `มีแคชแล้วขึ้นทันทีระหว่างรอเน็ต`: `loadStaffBrief` ค้างไว้ ต้องเห็นเนื้อหาจากแคชหลัง pump แรก
  - `ข้อมูลจากเครื่องมีแถบบอกเวลาที่บันทึก`
  - `ถูกนำออกจากรอบ ล้างเนื้อหาบนจอ`: แคชขึ้นก่อน แล้วโหลดได้ 403 ต้องไม่เห็น `กุ้ง` อีก
  - `แตะต้องระวังไปหน้ารายชื่อ` และ `แตะค้างจ่ายไปหน้าค้างชำระ`
  - `ภาษาอังกฤษ ตัวอักษร 1.3 เท่า จอกว้าง 360 ไม่ล้น`
- [ ] **Step 2: รันให้เห็นว่าไม่ผ่าน:** `flutter test test/screens/staff_brief_screen_test.dart`
- [ ] **Step 3: เขียนหน้าจอและ ARB** คีย์ขึ้นต้น `staffBrief` ครบสามภาษา คำว่า "พรุ่งนี้" คำนวณในเครื่องจาก `departure_date` เพื่อให้ถูกตอนออฟไลน์ แถวที่แตะได้เปิด `StaffManifestScreen`, `StaffOutstandingScreen`, `StaffShoppingScreen`, `StaffFeesScreen`, `StaffRentalsScreen`
- [ ] **Step 4: ให้ `staff_shift_reminder` เปิดบรีฟ** ด้วย `_openStaffBrief(data)` ตามแบบ `_openStaffShopping` ส่ง `trip_title` ไปด้วย และเอาออกจาก `_readOnlyTypes` เพิ่มเทสต์ว่า `NotificationNavigator.hasDestination('staff_shift_reminder')` เป็นจริง
- [ ] **Step 5: รัน** `flutter gen-l10n && flutter test test/screens/staff_brief_screen_test.dart test/l10n/app_languages_test.dart` ให้ผ่าน

### Task 7: การ์ดบรีฟบนแท็บงานสตาฟ

**Files (ใน `luilaykhao-app/`):**
- Create: `lib/widgets/staff_brief_card.dart`
- Modify: `lib/screens/profile_staff.part.dart` ก่อน `_StaffVehicleShareSlot` (ราวบรรทัด 172)
- Test: `test/widgets/staff_brief_card_test.dart`

**Interfaces:**
- Produces: `List<Map<String, dynamic>> staffBriefSchedules(List<Map<String, dynamic>> schedules, DateTime today)`
- Produces: `StaffBriefCard({required List<Map<String, dynamic>> schedules, required void Function(Map<String, dynamic>) onOpen})`

- [ ] **Step 1: เขียนเทสต์ที่ยังไม่ผ่าน**

```dart
test('กลับวันนี้และออกอีกทริปพรุ่งนี้ เห็นทั้งสองรอบ', () {
  final rounds = [round(1, '2026-12-25', '2026-12-27'), round(2, '2026-12-28', '2026-12-29')];
  expect(staffBriefSchedules(rounds, DateTime(2026, 12, 27)).map((r) => r['id']), [1, 2]);
});

test('ไม่มีรอบใกล้ เลือกรอบถัดไปภายใน 7 วันรอบเดียว', () {
  final rounds = [round(3, '2027-01-03', '2027-01-04'), round(4, '2027-01-02', '2027-01-02')];
  expect(staffBriefSchedules(rounds, DateTime(2026, 12, 27)).map((r) => r['id']), [4]);
});

test('เกิน 7 วันหรือถูกยกเลิก ไม่ขึ้น', () {
  final rounds = [round(5, '2027-01-04', '2027-01-04'), round(6, '2026-12-28', '2026-12-28', status: 'cancelled')];
  expect(staffBriefSchedules(rounds, DateTime(2026, 12, 27)), isEmpty);
});
```

เพิ่ม widget test: แตะแถวแล้ว `onOpen` ได้รอบที่ถูกต้อง

- [ ] **Step 2: รันให้เห็นว่าไม่ผ่าน:** `flutter test test/widgets/staff_brief_card_test.dart`
- [ ] **Step 3: เขียนโค้ด** เลือกทุกรอบที่วันนี้อยู่ใน `[วันเดินทาง − 1, วันกลับ]` ถ้าไม่มีให้เลือกรอบใกล้สุดภายใน 7 วันรอบเดียว การ์ดเป็นแถวเตี้ยด้วย `StaffListCard` + `StaffMenuRow` เพื่อไม่ดันปุ่มสแกนเช็คอินลงไปมาก ข้อความมาจาก ARB
- [ ] **Step 4: รัน** `flutter gen-l10n && flutter test test/widgets/staff_brief_card_test.dart test/screens/staff_work_not_going_test.dart test/l10n/app_languages_test.dart` ให้ผ่าน

### Task 8: แท็บ "บทเรียน" ในหน้าแก้ไขทริป

**Files:**
- Create: `resources/js/components/AdminTripLessonsPanel.vue`
- Modify: `resources/js/pages/admin/TripEditPage.vue:31-50,1540,1552`
- Test: `tests/Unit/VueStyleImportOrderTest.php` (มีอยู่แล้ว)

**Interfaces:**
- Consumes: API จาก Task 2
- Produces: `<AdminTripLessonsPanel :trip-id="Number" />`

- [ ] **Step 1: เขียนแผง** ตามโครง `AdminReviewSummaryPanel.vue` และการปักหมุดแบบ `AnnouncementsPage.vue` มีฟอร์มเพิ่ม (หมวด + ข้อความ พร้อมตัวนับ 200) แก้ในแถว ปักหมุด และซ่อน/แสดง แถวที่ซ่อนอยู่ท้ายรายการ แจ้งผลด้วย `useToast` และ `apiErrorMessage` มีคำเตือน "อย่าใส่ชื่อหรืออาการของลูกค้า" ใต้ช่องข้อความ
- [ ] **Step 2: เพิ่มแท็บ** ปุ่ม "บทเรียน" และแผงเมื่อ `contentTab === 'lessons'` เพิ่ม `'lessons'` ในรายการค่าที่ยอมรับจาก `?tab=` ที่บรรทัด 1552
- [ ] **Step 3: ตรวจ** `php artisan test --filter VueStyleImportOrderTest && npm run build` แล้ว `grep -rl "trip-lessons" public/build/assets` ต้องพบไฟล์
- [ ] **Step 4: เปิดหน้าจริง** ที่ความกว้าง 1280 และ 390 เพิ่ม แก้ ปักหมุด และซ่อนอย่างละหนึ่งครั้ง

### Task 9: ตรวจรวม

- [ ] **Step 1:** `./vendor/bin/pint --dirty && composer run test` ต้องผ่านทั้งหมด
- [ ] **Step 2:** `cd luilaykhao-app && flutter analyze && flutter test` ต้องผ่านทั้งหมด
- [ ] **Step 3: ทดสอบบนเครื่องจำลอง** เพิ่มบทเรียนในหน้าแอดมิน เปิดบรีฟจากการ์ดแล้วเห็นบทเรียน ปิดแอป เปิดโหมดเครื่องบิน เปิดแอปใหม่ แล้วเปิดบรีฟได้พร้อมแถบเวลา
- [ ] **Step 4: เพิ่มหัวข้อ `StaffBriefService` ใน `CLAUDE.md`** สองถึงสามบรรทัด: ที่มาของตัวเลข ช่วงเวลาเปิด และกติกาลบแคชเมื่อหมดสิทธิ์

**ตอนขึ้นระบบจริง:** deploy เซิร์ฟเวอร์พร้อม migration ก่อน แล้วจึงปล่อยแอปรุ่นใหม่ แอปรุ่นเก่าทำงานเหมือนเดิม
