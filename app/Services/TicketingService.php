<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\BookingPassenger;
use App\Models\Trip;
use App\Models\TripSchedule;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * สถานะออกตั๋วเครื่องบินรายคน
 *
 * ออกตั๋วแล้วชื่อต้องตรงกับพาสปอร์ตทุกตัว สายการบินส่วนมากไม่ให้แก้ จึงล็อกชื่อฝั่ง
 * ลูกค้า ({@see guard()}) ปิดการส่งต่อที่นั่ง และขั้น "คืนเต็มจำนวน" ของใบจองใช้ไม่ได้
 * อีก (BookingService) — ทีมงานยังแก้ให้ได้เพราะเป็นคนคุยกับสายการบิน
 */
class TicketingService
{
    public const LOCKED_MESSAGE = 'ออกตั๋วเครื่องบินของคนนี้แล้ว แก้ชื่อเองไม่ได้ กรุณาติดต่อทีมงาน';

    /** ช่องที่ต้องตรงกับตั๋ว */
    private const LOCKED_FIELDS = ['name_en', 'first_name_en', 'last_name_en'];

    /**
     * บันทึกสถานะตั๋วหลายคนในรอบเดียวกัน — id ที่ไม่ใช่คนของรอบนี้ถูกปฏิเสธทั้งชุด
     *
     * @param  list<array{passenger_id: int, ticketed: bool, pnr?: ?string, ticket_no?: ?string}>  $rows
     * @return int จำนวนคนที่เปลี่ยน
     *
     * @throws \Exception
     */
    public function save(TripSchedule $schedule, array $rows, ?User $actor): int
    {
        if (! $schedule->isFlight()) {
            throw new \Exception('รอบนี้ไม่ใช่รอบที่เดินทางด้วยเครื่องบิน');
        }

        return DB::transaction(function () use ($schedule, $rows, $actor) {
            $rows = collect($rows)->keyBy('passenger_id');
            $passengers = BookingPassenger::whereIn('id', $rows->keys())
                ->whereHas('booking', fn ($q) => $q
                    ->where('schedule_id', $schedule->id)
                    ->whereIn('status', ['confirmed', 'completed']))
                ->lockForUpdate()
                ->get();

            if ($passengers->count() !== $rows->count()) {
                throw new \Exception('มีรายชื่อที่ไม่ได้อยู่ในรอบนี้แล้ว กรุณาโหลดหน้าใหม่');
            }

            $changed = 0;
            foreach ($passengers as $passenger) {
                $row = $rows[$passenger->id];

                if ($row['ticketed'] && ! $passenger->isTicketed() && blank($passenger->name_en)) {
                    throw new \Exception("{$passenger->name} ยังไม่มีชื่อภาษาอังกฤษ ออกตั๋วไม่ได้");
                }

                $passenger->forceFill($row['ticketed']
                    ? [
                        'ticketed_at' => $passenger->ticketed_at ?? now(),
                        'ticketed_by' => $passenger->ticketed_by ?? $actor?->id,
                        'ticket_pnr' => self::code($row['pnr'] ?? null),
                        'ticket_no' => self::code($row['ticket_no'] ?? null),
                    ]
                    : self::blank());

                if ($passenger->isDirty()) {
                    $passenger->save();
                    $changed++;
                }
            }

            return $changed;
        });
    }

    /** ค่าว่างของช่องตั๋วทั้งหมด — ใช้ตอนที่นั่งเปลี่ยนมือหรือย้ายรอบ */
    public static function blank(): array
    {
        return ['ticketed_at' => null, 'ticketed_by' => null, 'ticket_pnr' => null, 'ticket_no' => null];
    }

    /**
     * ลูกค้ากำลังจะเปลี่ยนชื่อบนตั๋วที่ออกไปแล้วหรือเปล่า — คืนข้อความ หรือ null เมื่อบันทึกได้
     * ส่งชื่อเดิมมาซ้ำ (แก้แค่วันหมดอายุพาสปอร์ต) ไม่ถือว่าเปลี่ยน
     *
     * @param  array<string, mixed>  $data
     */
    public static function guard(BookingPassenger $passenger, array $data): ?string
    {
        if (! $passenger->isTicketed()) {
            return null;
        }

        // Border Pass ล้างชื่อพาสปอร์ตออกจากระบบ — ตั๋วจะไม่มีชื่อให้เทียบ
        if (($data['travel_document'] ?? null) === Trip::DOC_BORDER_PASS
            && $passenger->travel_document !== Trip::DOC_BORDER_PASS) {
            return __(self::LOCKED_MESSAGE);
        }

        [$first, $last] = $passenger->nameEnParts();
        $current = ['name_en' => $passenger->name_en, 'first_name_en' => $first, 'last_name_en' => $last];

        foreach (self::LOCKED_FIELDS as $field) {
            if (array_key_exists($field, $data) && filled($data[$field])
                && self::plain($data[$field]) !== self::plain($current[$field])) {
                return __(self::LOCKED_MESSAGE);
            }
        }

        return null;
    }

    /** ใบจองย้ายไปรอบอื่น — ตั๋วของรอบเดิมใช้ไม่ได้ และคำตอบเรื่องเอกสารเป็นของรอบเดิม */
    public function clearForBooking(Booking $booking): void
    {
        BookingPassenger::where('booking_id', $booking->id)
            ->whereNotNull('ticketed_at')
            ->get()
            ->each(fn (BookingPassenger $passenger) => $passenger->forceFill(self::blank())->saveQuietly());
    }

    private static function plain(mixed $value): string
    {
        return mb_strtoupper(preg_replace('/\s+/', ' ', trim((string) $value)));
    }

    private static function code(mixed $value): ?string
    {
        return mb_strtoupper(preg_replace('/\s+/', '', (string) $value)) ?: null;
    }
}
