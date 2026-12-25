# การ์ด "วันเดินทาง" แบบใหม่ — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** การ์ดหน้าจอล็อกทุกช่วงที่เป็นข้อความธรรมดา ใช้โครงใหม่ที่มีเวลาตัวใหญ่ ตัวนับถอยหลัง ขั้น ที่นั่ง จุดรับ และปุ่ม QR ในสามภาษา

**Architecture:** เซิร์ฟเวอร์ยังเป็นที่เดียวที่แต่งข้อความ คลาสใหม่ `TripActivityCard` ประกอบช่องใหม่ แล้ว `TripActivityService::stateFor()` รวมเข้ากับ state เดิม Dart ส่งต่อช่องใหม่ตอนเปิดการ์ด ส่วน Swift วาดอย่างเดียว

**Tech Stack:** Laravel (PHP 8.3), Flutter, SwiftUI / ActivityKit (iOS 16.2+)

**Spec:** `docs/superpowers/specs/2026-12-25-live-activity-card-design.md`

## Global Constraints

- การ์ดหน้าจอล็อกสูงไม่เกิน 160pt
- body ที่ส่งเข้า APNs ไม่เกิน 4096 ไบต์ (ไทย 1 ตัว = 6 ไบต์หลัง `json_encode`) ห้ามส่งประโยคเดียวกันซ้ำสองช่อง
- ช่องใหม่ใน `ContentState` เป็น optional ทุกช่อง และห้ามลบหรือเปลี่ยนความหมายของช่องเดิม
- คงโครงการ์ดมีรูปรถ (enroute/approaching/arriving) และ `ArrivedLockScreenView` เดิม
- ห้ามไล่สี เงา หรือแคปซูล ปุ่มมุมโค้ง 10
- ห้ามส่งรูป QR เบอร์โทร หรือชื่อผู้โดยสารเข้าการ์ด
- ข้อความใหม่ทุกประโยคมีคำแปลใน `lang/en.json` และ `lang/zh.json` เวลาไทยพิมพ์ "20:00 น." ภาษาอื่น "20:00"
- `luilaykhao-app/` เป็น git repo แยก ห้าม commit หรือ push จนกว่าเจ้าของจะสั่ง และห้าม `dart format` ทั้งโฟลเดอร์

## Review Focus

- ตัวนับถอยหลังครบแล้วแต่ push ถัดไปยังไม่มา: ซ่อนตัวนับ ไม่ค้าง 0:00 หรือนับติดลบ (Task 1, 4)
- เพื่อนที่ถือที่นั่งเดียวในใบจองกลุ่ม: เห็นเฉพาะที่นั่งตัวเอง ไม่เห็นของคนอื่น (Task 1)
- ชื่อทริป จุดรับ หรือประกาศยาวมาก: ตัดท้าย การ์ดไม่เกิน 160pt และไม่เกิน 4KB (Task 3, 5)
- เซิร์ฟเวอร์เก่ากับแอปใหม่ (ไม่มีช่องใหม่): การ์ดวาดจาก headline/detail ได้ ไม่ว่างเปล่า (Task 4, 5)
- ซิงก์หลายคนต่างภาษาในรอบเดียวกัน: ภาษาของคนก่อนหน้าไม่รั่วไปคนถัดไป (Task 2)

## สัญญาของช่องใหม่

state (snake_case) → ContentState (camelCase) ทุกช่อง nullable:

| state | ContentState | ชนิด | ความหมาย |
|---|---|---|---|
| `caption` | `caption` | string | บรรทัดเล็กเหนือตัวใหญ่ |
| `title` | `title` | string | ตัวใหญ่ (null = ใช้ headline) |
| `note` | `note` | string | บรรทัดรอง (null = ใช้ detail) |
| `place` | `place` | string | จุดรับ/จุดส่ง/จุดนัดพบ |
| `countdown_to` | `countdownTo` | ISO8601 มี timezone | เวลาจริงที่นับไปหา |
| `step_labels` | `stepLabels` | string[] | ชื่อขั้น (null = ขีดไม่มีชื่อ) |
| `step_total` | `stepTotal` | int | จำนวนขั้น (null = ไม่มีขั้น) |
| `step_index` | `stepIndex` | int | ขั้นปัจจุบัน เริ่มที่ 0 |
| `seat_label` | `seatLabel` | string | "ที่นั่ง A3" |
| `pass_label` | `passLabel` | string | ข้อความปุ่ม (null = ไม่มีปุ่ม) |
| `minute_unit` | `minuteUnit` | string | "นาที" / "min" / "分钟" |
| `short_text` | `shortText` | string | ข้อความสั้นใน Dynamic Island เช่น "20:00" |

---

### Task 1: `TripActivityCard` ประกอบช่องใหม่

**Files:**
- Create: `app/Services/TripActivityCard.php`
- Test: `tests/Feature/TripActivityCardTest.php`

**Interfaces:**
- Consumes: `TripActivityViewer` (`point`, `pin`, `boarded`, `missed`, `seatsOf()`), `TransitLines::presentList()`, `AppLocale::isForeign()`
- Produces:
  - `const EMPTY` = 12 ช่องข้างบนเป็น null ทั้งหมด
  - `clock(Carbon $wallClock): string`
  - `steps(string $set, int $index): array` โดย `$set` เป็น `pickup|trip|flight`
  - `segments(int $total, int $index): array` คืน `step_total = null` เมื่อเกิน 10
  - `seatLabel(Booking $booking, ?int $userId): ?string`
  - `placeNote(?SchedulePickupPoint $point, ?string $vehicleLabel): ?string`
  - `countdownTo(?Carbon $wallClock): ?string` แปลงเวลาไทยเป็นเวลาจริง คืน null เมื่อเวลาผ่านไปแล้ว
  - `passLabel(Booking $booking, TripActivityViewer $viewer, bool $flight = false): ?string`

- [ ] **Step 1: เขียนเทสต์ที่ยังไม่ผ่าน** (ใช้ setUp แบบเดียวกับ `TripLiveActivityTest`)

```php
test_clock_follows_the_language            // th "20:00 น."  en "20:00"  zh "20:00"
test_pickup_steps_have_four_names          // ['เตรียมตัว','รถกำลังมา','รถถึง','ขึ้นรถ'], total 4
test_more_than_ten_segments_has_no_steps   // segments(10,3)['step_total'] === 10; segments(11,3)['step_total'] === null
test_owner_sees_only_seats_no_member_holds // A1 เจ้าของ, A2 เพื่อน → เจ้าของ "ที่นั่ง A1", เพื่อน "ที่นั่ง A2"
test_nameless_seats_match_by_order         // passenger_name ว่างทุกแถว → จับตามลำดับ
test_a_seat_with_another_name_is_not_guessed // มีชื่อแต่ไม่ตรงใคร → null
test_four_seats_become_a_count             // "4 ที่นั่ง"; 3 ที่ → "ที่นั่ง A1, A2, A3"
test_join_trip_has_no_seat_label           // null
test_landmark_wins_over_station            // meeting_spot มี → ใช้; ไม่มี → "BTS หมอชิต ทางออก 1"
test_countdown_is_a_real_instant           // 20:00 ไทย → 13:00Z; เวลาที่ผ่านแล้ว → null
test_pass_button_needs_a_confirmed_waiting_traveller // confirmed+รอ → "QR ขึ้นรถ"; pending / ขึ้นแล้ว / ตกรถ → null; บิน → "QR เช็คอิน"
```

- [ ] **Step 2: รัน** `php artisan test --filter TripActivityCardTest` คาดว่า FAIL: class not found
- [ ] **Step 3: เขียนคลาสตาม Interfaces** ที่นั่งอ่านจาก `BookingSeat.seat_id` คนที่แจ้งไม่ไปไม่นับ และ `summary()` ของ `TransitLines` เป็นไทยล้วน จึงให้ประกอบจาก `presentList($point->tr('transit'))` เอง
- [ ] **Step 4: เพิ่มคำแปล** ของทุกประโยคในคลาสนี้ลง `lang/en.json`, `lang/zh.json` แล้วรัน `php artisan test --filter "TripActivityCardTest|AppLocaleTest"` คาดว่า PASS

### Task 2: ต่อเข้ากับ `stateFor()` และทำสามภาษา

**Files:**
- Modify: `app/Services/TripActivityService.php` (`stateFor`, `flightStateFor`, `copyFor`, `flightCopy`, `countdownLabel`, legs, `withAnnouncement`, `arrivalCard`, `vehicleCard`, `endState`, `relations`)
- Modify: `app/Services/PickupDelayService.php` (`shortNote`), `lang/en.json`, `lang/zh.json`
- Test: `tests/Feature/TripActivityCardStatesTest.php`

**Interfaces:**
- Consumes: ทุกเมธอดของ Task 1
- Produces: `stateFor()` คืนคีย์เดิมครบ บวก 12 ช่องใหม่เสมอ ทั้งรอบรถและรอบบิน

- [ ] **Step 1: เขียนเทสต์หนึ่งกรณีต่อหนึ่งแถว** ของตาราง "แต่ละช่วงโชว์อะไร" ใน spec โดยเช็ก `caption`, `title`, `step_index`, `step_total`, `pass_label` ตามตาราง และเพิ่ม

```php
test_holiday_warning_replaces_the_vehicle_note   // note มี "หยุดยาว" และไม่มีชื่อรถ
test_announcement_does_not_repeat_its_text       // caption "ประกาศจากทีมงาน", title/note null, step_total null
test_english_viewer_gets_no_thai                 // ทุกช่องข้อความไม่มีอักษรไทย (ข้อมูลแอดมินในเทสต์เป็นอังกฤษ)
test_chinese_viewer_gets_no_thai
test_two_viewers_of_one_booking_keep_their_own_language // en แล้ว th; app()->getLocale() หลังจบเท่าเดิม
test_no_user_id_stays_thai                       // stateFor($booking) ขณะ locale = en → ไทย
```

- [ ] **Step 2: รัน** `php artisan test --filter TripActivityCardStatesTest` คาดว่า FAIL: ไม่มีคีย์ `caption`
- [ ] **Step 3: แยก `stateFor()` เป็นตัวห่อภาษา** กับ `buildState(Booking $booking, ?int $userId): ?array` ตัวห่อใช้ภาษาของ `User` ตาม id (จำไว้ในคลาส) และใช้ไทยเมื่อ id เป็น null ส่วน `endState()` ใช้ภาษาของ `LiveActivity.user_id`
- [ ] **Step 4: เปลี่ยนข้อความไทยทุกประโยคเป็น `__()` พร้อม `:placeholder`** ชื่อทริป จุดรับ จุดนัดพบ และประกาศอ่านผ่าน `->tr()` วันที่ใช้ `AppLocale::shortDate()` ชื่อจุดในกำหนดการไม่มีระบบแปล จึงแสดงตามที่กรอก
- [ ] **Step 5: เติม 12 ช่องในทุกทางออก** (รถ บิน legs ประกาศ ตกรถ จบทริป) โดยเริ่มจาก `TripActivityCard::EMPTY` และเพิ่ม `seats` ใน `relations()`
- [ ] **Step 6: รัน** `php artisan test --filter "TripActivity|TripLiveActivity|HomeWidget|PickupWait|StaffPickupArrival|AppLocale"` คาดว่า PASS โดยไม่แก้ข้อความไทยที่เทสต์เดิมคาดไว้

### Task 3: ส่งช่องใหม่ถึงเครื่อง

**Files:**
- Modify: `app/Services/TripActivityService.php` (`contentState`, `endState`, `shouldPush`)
- Test: `tests/Feature/TripActivityCardPushTest.php`

**Interfaces:**
- Consumes: state จาก Task 2
- Produces: content-state 31 คีย์ (19 เดิม + 12 ใหม่) ตามตารางสัญญา

- [ ] **Step 1: เขียนเทสต์ผ่าน `Http::fake()`** ตามแบบ `ApnsLiveActivityTest`

```php
test_update_and_end_carry_the_same_keys   // array_keys เท่ากัน และครบ 31 คีย์
test_a_new_field_is_pushed_at_once        // แก้เฉพาะ meeting_spot → sync() ยิงทันที ไม่รอ 20 นาที
test_nothing_changed_is_not_pushed        // sync() ซ้ำ → ไม่ยิง
test_the_longest_card_fits_in_4kb         // ชื่อทริป 120 ตัว จุดรับ 120 ประกาศ 60/110 URL รูป 200×2 → strlen($request->body()) < 4096
test_android_payload_leaves_the_new_fields_out // FCM data จำกัด 4KB เช่นกัน และ Android ไม่ได้วาดช่องใหม่
```

- [ ] **Step 2: รัน** `php artisan test --filter TripActivityCardPushTest` คาดว่า FAIL
- [ ] **Step 3: เพิ่มคีย์ใน `contentState()` และ `endState()`** ตัด 12 ช่องใหม่ออกก่อน `json_encode` ใน `pushToAndroid()` และให้ `shouldPush()` เทียบ 12 ช่องใหม่ ถ้าขนาดเกิน ให้ `Str::limit` ที่ `place` 60 และ `note` 90 ตัวอักษร
- [ ] **Step 4: รันซ้ำ** คาดว่า PASS แล้วรัน `./vendor/bin/pint --dirty`

### Task 4: Dart และตัวรับฝั่ง iOS

**Files:**
- Modify: `luilaykhao-app/lib/models/trip_activity_state.dart`, `luilaykhao-app/ios/Runner/LiveActivityChannel.swift`, `luilaykhao-app/ios/LiveActivity/TripActivityAttributes.swift`
- Test: `luilaykhao-app/test/trip_activity_state_test.dart`

**Interfaces:**
- Produces (Swift): 12 ช่อง optional ใน `ContentState`, `static func instant(_ value: String?) -> Date?` ที่อ่านได้ทั้งมีและไม่มีเศษวินาที, `var countdown: ClosedRange<Date>?` ที่เป็น nil เมื่อเวลาผ่านแล้ว

- [ ] **Step 1: เขียนเทสต์ Dart**

```dart
'the new card fields reach the iOS card'      // 12 คีย์ใน toContentState() ค่าตรงกับ json
'an older server leaves the new fields null'  // ไม่มีช่องใหม่ → null และ headline ยังอยู่
'clock times are sent without milliseconds'   // waitUntil และ countdownTo ไม่มี '.'
```

- [ ] **Step 2: รัน** `flutter test test/trip_activity_state_test.dart` คาดว่า FAIL
- [ ] **Step 3: เพิ่มช่องใน Dart** และตัดเศษวินาทีก่อนส่ง แล้วเพิ่มช่องเดียวกันใน Swift ทั้งสองไฟล์ ให้ `waitTimer` ใช้ `instant(_:)`
- [ ] **Step 4: รันซ้ำ** คาดว่า PASS และ `flutter analyze` ไม่มีข้อผิดพลาดใหม่

### Task 5: วาดการ์ดใหม่และ Dynamic Island

**Files:**
- Create: `luilaykhao-app/ios/LiveActivity/TripStageCard.swift` (`TripStageCard`, `StageSteps`, `CountdownPill`, `PassButton`)
- Modify: `luilaykhao-app/ios/LiveActivity/TripActivityWidget.swift`, `luilaykhao-app/ios/Runner.xcodeproj/project.pbxproj`, `luilaykhao-app/ios/scripts/add_live_activity_target.rb`

**Interfaces:**
- Consumes: `ContentState` จาก Task 4
- Produces: `struct TripStageCard: View { let state: TripActivityAttributes.ContentState; let tripTitle: String }` ไม่ผูกกับ `ActivityViewContext` จึงเรนเดอร์เป็นภาพนอกวิดเจ็ตได้

- [ ] **Step 1: เขียน `TripStageCard`** ตามโครงใน spec โดย `title ?? headline`, `note ?? detail` ไม่มี `stepTotal` ให้ใช้ `ProgressBar(value: progress)` เดิม ยกเว้นประกาศที่ไม่วาดแถบ ปุ่มใช้ `Link` ไป `luilaykhao://check-in`
- [ ] **Step 2: แก้ตัวเลือกใน `LockScreenView`** เป็น: `arrived` + `plate` → การ์ดเดิม, `enroute|approaching|arriving` + `vehicleSummary` → การ์ดรูปรถเดิม, ที่เหลือ → `TripStageCard` แล้วลบ `TextLockScreenView`
- [ ] **Step 3: ใช้ `minuteUnit ?? "นาที"`** แทนคำที่เขียนตายตัว และทำ Dynamic Island ตาม spec (`shortText` เมื่อไม่มี `etaMinutes`)
- [ ] **Step 4: เพิ่มไฟล์ใหม่เข้าเป้าหมาย `LiveActivityExtension`** โดยไม่ให้ลำดับ embed phase ก่อน "Thin Binary" เปลี่ยน แล้วรัน `flutter build ios --simulator --debug` คาดว่าสำเร็จ
- [ ] **Step 5: เรนเดอร์ภาพทุกช่วง** ด้วย `ImageRenderer` ใน simulator ที่กว้าง 360pt ทั้งไทย อังกฤษ จีน กรณีข้อความยาวสุด และกรณีไม่มีช่องใหม่ เช็กว่าสูงไม่เกิน 160pt ทุกภาพ แล้วเปิดดูเองทุกภาพ โค้ดเรนเดอร์อยู่ใน scratchpad ไม่เข้า repo

### Task 6: ตรวจทั้งชุด

- [ ] **Step 1: รัน** `composer run test` และ `flutter test` ใน `luilaykhao-app/` คาดว่าเขียวทั้งหมด
- [ ] **Step 2: อัปเดตหัวข้อ Live Activity ใน `CLAUDE.md`** ให้มี `TripActivityCard`, ช่องใหม่, กติกาไม่ส่งข้อความซ้ำ และการตามภาษาของผู้ใช้
- [ ] **Step 3: ส่งภาพทุกช่วงให้เจ้าของดู** พร้อมบอกลำดับขึ้นระบบ: เซิร์ฟเวอร์ก่อน แล้วค่อยออกแอป
