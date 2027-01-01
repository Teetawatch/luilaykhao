<?php

namespace App\Services;

use App\Models\CountryContact;
use App\Models\TripSchedule;
use App\Support\Countries;

/**
 * การ์ดช่วยเหลือตอนอยู่ต่างประเทศ: เบอร์ฉุกเฉิน สถานทูตไทย ประกัน ที่พักภาษาท้องถิ่น
 *
 * ส่งให้เฉพาะคนในรอบ (ชื่อโรงแรมกับเลขกรมธรรม์ไม่ใช่ข้อมูลสาธารณะ) และส่งมาก้อนเดียว
 * ให้แอปเก็บไว้เปิดตอนไม่มีเน็ต
 */
class TravelHelpService
{
    /**
     * สายด่วนกรมการกงสุล 24 ชั่วโมง — เบอร์เดียวที่ใช้ได้จากทุกประเทศ
     * (ตรวจกับประกาศกระทรวงการต่างประเทศเมื่อ 31 ธ.ค. 2026)
     */
    public const CONSULAR_HOTLINE = '+66 2 572 8442';

    /** ช่องของโรงแรมหนึ่งแห่งใน travel_info */
    public const HOTEL_FIELDS = ['name', 'name_local', 'address', 'address_local', 'phone', 'map_url', 'dates'];

    /** @return array<string, mixed> */
    public function payload(TripSchedule $schedule): array
    {
        $trip = $schedule->trip;
        $info = $schedule->travel_info ?? [];
        $international = (bool) $trip?->isInternational();
        $code = $international ? $trip->country_code : null;
        $contact = $international ? CountryContact::forCountry($code) : null;

        return [
            'country' => $code ? [
                'code' => $code,
                'name' => __(Countries::name($code)),
                'flag' => Countries::flag($code),
                'timezone' => $trip->destinationTimezone(),
            ] : null,
            'emergency' => collect(Countries::emergency($code))
                ->map(fn (string $phone, string $label) => ['label' => __($label), 'phone' => $phone])
                ->values()
                ->all(),
            'embassy' => $contact ? [
                'name' => $contact->embassy_name,
                'phone' => $contact->phone,
                'emergency_phone' => $contact->emergency_phone,
                'address' => $contact->address,
                'address_local' => $contact->address_local,
                'map_url' => $contact->map_url,
                'website' => $contact->website,
                'checked_on' => $contact->checked_on?->toDateString(),
            ] : null,
            'consular_hotline' => $international ? self::CONSULAR_HOTLINE : null,
            'insurance' => filled($info['insurance'] ?? null) ? [
                'company' => $info['insurance']['company'] ?? null,
                'policy_no' => $info['insurance']['policy_no'] ?? null,
                'phone' => $info['insurance']['phone'] ?? null,
                'note' => $info['insurance']['note'] ?? null,
            ] : null,
            'hotels' => array_values(array_map(
                fn (array $hotel) => array_merge(array_fill_keys(self::HOTEL_FIELDS, null), array_intersect_key($hotel, array_flip(self::HOTEL_FIELDS))),
                array_filter($info['hotels'] ?? [], 'is_array'),
            )),
        ];
    }

    /**
     * @param  array<string, mixed>  $data  ผ่านการตรวจแล้ว
     */
    public function save(TripSchedule $schedule, array $data): void
    {
        $insurance = array_filter(array_intersect_key($data['insurance'] ?? [], array_flip(['company', 'policy_no', 'phone', 'note'])), 'filled');
        $hotels = array_values(array_filter(array_map(
            fn (array $hotel) => array_filter(array_intersect_key($hotel, array_flip(self::HOTEL_FIELDS)), 'filled'),
            $data['hotels'] ?? [],
        )));

        // จุดนัดพบตอนถึงปลายทาง (ArrivalModeService) — ฟอร์มรุ่นเก่าไม่ส่งคีย์นี้ ของเดิมต้องอยู่
        $meeting = array_key_exists('arrival_meeting', $data)
            ? array_filter(array_intersect_key($data['arrival_meeting'] ?? [], array_flip(['point', 'map_url', 'note'])), 'filled')
            : ($schedule->travel_info['arrival_meeting'] ?? []);

        $schedule->update(['travel_info' => $insurance === [] && $hotels === [] && $meeting === []
            ? null
            : ['insurance' => $insurance, 'hotels' => $hotels, 'arrival_meeting' => $meeting]]);
    }
}
