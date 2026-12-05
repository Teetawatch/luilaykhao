<?php

namespace App\Services;

use App\Models\SmartNotification;
use App\Models\StaffApplication;
use App\Models\User;
use App\Support\AppLocale;
use App\Support\MediaDisk;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Guard as SpatieGuard;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * รับสมัครสตาฟฟรีแลนซ์ — ทุกการเปลี่ยนสถานะผ่านที่นี่ และตรวจสถานะใต้ lock
 *
 * อนุมัติ = ใส่บทบาท staff เพิ่ม (ไม่ล้างบทบาทเดิม ผู้สมัครยังจองทริปในฐานะลูกค้าได้)
 * จากนั้นทีมงานใส่ชื่อเข้ารอบได้ตามปกติ — การรับงานเองจากกระดานงานเป็นเฟสถัดไป
 *
 * บัตรประชาชนกับรูปถ่ายอยู่บนดิสก์ส่วนตัว (staff-applications/) เปิดดูได้ผ่าน signed URL
 * อายุสั้นเท่านั้น ใบที่ไม่ผ่านหรือถอนแล้วลบไฟล์และเลขบัตรทิ้งทันที — ไม่เก็บข้อมูล
 * ตัวตนของคนที่ไม่ได้มาทำงานด้วยไว้นานเกินจำเป็น
 */
class StaffApplicationService
{
    /** บทบาทที่ถือว่าเป็นทีมงานอยู่แล้ว ไม่ต้องสมัคร */
    public const TEAM_ROLES = ['staff', 'admin', 'operator'];

    public function __construct(private MailService $mail) {}

    // ── ผู้สมัคร ─────────────────────────────────────────────────────

    public function latestFor(User $user): ?StaffApplication
    {
        return StaffApplication::where('user_id', $user->id)->latest('id')->first();
    }

    /**
     * ผู้ใช้คนนี้ส่งใบสมัครใหม่ได้ไหม — null = ได้ ไม่งั้นคืนเหตุผล (already_staff | open | wait)
     */
    public function blockReason(User $user, ?StaffApplication $latest = null): ?string
    {
        if ($user->hasAnyRole(self::TEAM_ROLES)) {
            return 'already_staff';
        }

        $latest ??= $this->latestFor($user);
        if ($latest?->isOpen()) {
            return 'open';
        }
        if ($this->reapplyAt($latest)?->isFuture()) {
            return 'wait';
        }

        return null;
    }

    /** ไม่ผ่านแล้วสมัครใหม่ได้ตั้งแต่เมื่อไร */
    public function reapplyAt(?StaffApplication $latest): ?Carbon
    {
        if ($latest?->status !== StaffApplication::STATUS_REJECTED || ! $latest->reviewed_at) {
            return null;
        }

        return $latest->reviewed_at->copy()->addDays(StaffApplication::REAPPLY_AFTER_DAYS);
    }

    /**
     * ส่งใบสมัคร — ใบใหม่ หรือแก้ใบที่ทีมงานขอข้อมูลเพิ่มแล้วส่งกลับ (กลับไปรอพิจารณา)
     *
     * @param  array<string, mixed>  $data  ผ่าน validation ของ controller แล้ว
     */
    public function submit(User $user, array $data, ?UploadedFile $idCardImage, ?UploadedFile $photo, ?string $ip): StaffApplication
    {
        // เก็บไฟล์ก่อนเปิด transaction — อัปโหลดขึ้น R2 ช้า ไม่ควรถือ lock ไว้ระหว่างนั้น
        $newIdCard = $idCardImage ? $this->storeFile($idCardImage) : null;
        $newPhoto = $photo ? $this->storeFile($photo) : null;

        try {
            [$application, $replaced, $resubmitted] = DB::transaction(function () use ($user, $data, $newIdCard, $newPhoto, $ip) {
                // lock แถวผู้ใช้ กันกดส่งซ้ำสองครั้งพร้อมกันแล้วได้สองใบ
                User::whereKey($user->id)->lockForUpdate()->first();

                $latest = $this->latestFor($user);
                $editing = $latest?->status === StaffApplication::STATUS_NEEDS_INFO ? $latest : null;

                if (! $editing) {
                    $reason = $this->blockReason($user, $latest);
                    if ($reason !== null) {
                        throw new \Exception(match ($reason) {
                            'already_staff' => __('บัญชีนี้เป็นทีมงานอยู่แล้ว ไม่ต้องสมัครใหม่ครับ'),
                            'open' => __('ส่งใบสมัครไว้แล้ว ทีมงานกำลังพิจารณาอยู่ครับ'),
                            default => __('สมัครใหม่ได้ตั้งแต่ :date', ['date' => AppLocale::fullDate($this->reapplyAt($latest))]),
                        });
                    }
                }

                if (! $editing && (! $newIdCard || ! $newPhoto)) {
                    throw new \Exception(__('กรุณาแนบรูปบัตรประชาชนและรูปถ่ายของคุณ'));
                }

                $fields = [
                    'full_name' => trim((string) $data['full_name']),
                    'nickname' => self::clean($data['nickname'] ?? null),
                    'phone' => trim((string) $data['phone']),
                    'line_id' => self::clean($data['line_id'] ?? null),
                    'birth_date' => $data['birth_date'],
                    'province' => self::clean($data['province'] ?? null),
                    'id_card_number' => preg_replace('/\D/', '', (string) $data['id_card_number']),
                    'positions' => array_values(array_unique($data['positions'])),
                    'skills' => array_values(array_unique($data['skills'] ?? [])),
                    'regions' => array_values(array_unique($data['regions'])),
                    'availability' => $data['availability'],
                    'experience_years' => (int) $data['experience_years'],
                    'experience' => trim((string) $data['experience']),
                    'emergency_contact_name' => trim((string) $data['emergency_contact_name']),
                    'emergency_contact_phone' => trim((string) $data['emergency_contact_phone']),
                    'consented_at' => now(),
                    'consent_ip' => $ip,
                    'submitted_at' => now(),
                    'status' => StaffApplication::STATUS_PENDING,
                ];

                $replaced = [];
                if ($newIdCard) {
                    $replaced[] = $editing?->id_card_image;
                    $fields['id_card_image'] = $newIdCard;
                }
                if ($newPhoto) {
                    $replaced[] = $editing?->photo;
                    $fields['photo'] = $newPhoto;
                }

                if ($editing) {
                    $locked = StaffApplication::lockForUpdate()->findOrFail($editing->id);
                    $locked->update($fields);

                    return [$locked, array_filter($replaced), true];
                }

                return [StaffApplication::create($fields + ['user_id' => $user->id]), [], false];
            });
        } catch (\Throwable $e) {
            $this->deleteFiles([$newIdCard, $newPhoto]);
            throw $e;
        }

        $this->deleteFiles($replaced);

        $this->notifyTeam(
            $application,
            $resubmitted ? 'ผู้สมัครสตาฟส่งข้อมูลเพิ่มแล้ว' : 'ใบสมัครสตาฟฟรีแลนซ์ใหม่',
            $application->full_name.' · '.$this->positionsLabel($application).' · ประสบการณ์ '.$application->experience_years.' ปี',
        );

        return $application->fresh();
    }

    /** ผู้สมัครถอนใบสมัครเอง — ได้ระหว่างรอพิจารณา */
    public function withdraw(StaffApplication $application): StaffApplication
    {
        $withdrawn = DB::transaction(function () use ($application) {
            $locked = StaffApplication::lockForUpdate()->findOrFail($application->id);
            if (! $locked->isOpen()) {
                throw new \Exception(__('ใบสมัครนี้พิจารณาเสร็จแล้ว ถอนไม่ได้'));
            }

            $files = [$locked->id_card_image, $locked->photo];
            $locked->update([
                'status' => StaffApplication::STATUS_WITHDRAWN,
                'id_card_number' => null,
                'id_card_image' => null,
                'photo' => null,
            ]);

            return [$locked, $files];
        });

        $this->deleteFiles($withdrawn[1]);

        return $withdrawn[0]->fresh();
    }

    // ── ทีมงาน ──────────────────────────────────────────────────────

    /**
     * อนุมัติ — ใส่บทบาท staff และคัดข้อมูลที่บัญชียังไม่มี (เบอร์ เลขบัตรสำหรับใบขออนุญาต)
     */
    public function approve(StaffApplication $application, User $admin, ?string $message, float|int|string|null $dayRate): StaffApplication
    {
        $approved = DB::transaction(function () use ($application, $admin, $message, $dayRate) {
            $locked = StaffApplication::lockForUpdate()->findOrFail($application->id);
            if (! $locked->isOpen()) {
                throw new \Exception('ใบสมัครนี้พิจารณาไปแล้ว');
            }

            $user = User::lockForUpdate()->findOrFail($locked->user_id);
            $user->assignRole(self::staffRole());

            $profile = [];
            if (blank($user->phone)) {
                $profile['phone'] = $locked->phone;
            }
            if (blank($user->id_card) && filled($locked->id_card_number)) {
                $profile['id_card'] = $locked->id_card_number;
            }
            // ข้อมูลที่ใช้ตอนลงงานจริง (ใบขออนุญาตอุทยาน การ์ดแนะนำทีมงาน ผู้ติดต่อฉุกเฉิน)
            // เติมเฉพาะช่องที่บัญชียังว่าง ไม่ทับสิ่งที่เจ้าของบัญชีกรอกเอง
            foreach ([
                'nickname' => $locked->nickname,
                'birth_date' => $locked->birth_date?->toDateString(),
                'emergency_contact' => $locked->emergency_contact_name,
                'emergency_phone' => $locked->emergency_contact_phone,
            ] as $column => $value) {
                if (blank($user->{$column}) && filled($value)) {
                    $profile[$column] = $value;
                }
            }
            if (empty($user->staff_skills) && ! empty($locked->skills)) {
                $profile['staff_skills'] = collect($locked->skills)
                    ->map(fn ($k) => StaffApplication::SKILLS[$k] ?? null)
                    ->filter()->values()->all();
            }
            if ($dayRate !== null && $dayRate !== '') {
                $profile['staff_day_rate'] = round((float) $dayRate, 2);
            }
            if ($profile) {
                $user->forceFill($profile)->save();
            }

            $locked->update([
                'status' => StaffApplication::STATUS_APPROVED,
                'reviewed_by_id' => $admin->id,
                'reviewed_at' => now(),
                'review_message' => self::clean($message),
            ]);

            return $locked;
        });

        $this->notifyApplicant(
            $approved,
            'staff_application_approved',
            'ยินดีต้อนรับสู่ทีมลุยเลเขา 🎉',
            'ใบสมัครสตาฟของคุณผ่านแล้ว ทีมงานจะติดต่อเรื่องงานแรกเร็ว ๆ นี้',
        );

        return $approved->fresh();
    }

    public function requestInfo(StaffApplication $application, User $admin, string $message): StaffApplication
    {
        $updated = DB::transaction(function () use ($application, $admin, $message) {
            $locked = StaffApplication::lockForUpdate()->findOrFail($application->id);
            if ($locked->status !== StaffApplication::STATUS_PENDING) {
                throw new \Exception('ขอข้อมูลเพิ่มได้เฉพาะใบที่รอพิจารณาอยู่');
            }

            $locked->update([
                'status' => StaffApplication::STATUS_NEEDS_INFO,
                'reviewed_by_id' => $admin->id,
                'reviewed_at' => now(),
                'review_message' => trim($message),
            ]);

            return $locked;
        });

        $this->notifyApplicant(
            $updated,
            'staff_application_info_needed',
            'ทีมงานขอข้อมูลเพิ่มสำหรับใบสมัครสตาฟ',
            trim($message).' — แตะเพื่อแก้ไขใบสมัครแล้วส่งอีกครั้ง',
        );

        return $updated->fresh();
    }

    public function reject(StaffApplication $application, User $admin, string $reason): StaffApplication
    {
        [$rejected, $files] = DB::transaction(function () use ($application, $admin, $reason) {
            $locked = StaffApplication::lockForUpdate()->findOrFail($application->id);
            if (! $locked->isOpen()) {
                throw new \Exception('ใบสมัครนี้พิจารณาไปแล้ว');
            }

            $files = [$locked->id_card_image, $locked->photo];
            $locked->update([
                'status' => StaffApplication::STATUS_REJECTED,
                'reviewed_by_id' => $admin->id,
                'reviewed_at' => now(),
                'review_message' => trim($reason),
                'id_card_number' => null,
                'id_card_image' => null,
                'photo' => null,
            ]);

            return [$locked, $files];
        });

        $this->deleteFiles($files);

        $this->notifyApplicant(
            $rejected,
            'staff_application_rejected',
            'ผลการสมัครสตาฟ',
            'ขอบคุณที่สนใจร่วมงานกับเรา รอบนี้ยังไม่ผ่านการคัดเลือก: '.trim($reason),
        );

        return $rejected->fresh();
    }

    public function updateNote(StaffApplication $application, ?string $note): StaffApplication
    {
        $application->update(['admin_note' => self::clean($note)]);

        return $application->fresh();
    }

    // ── หน้าตาข้อมูล ────────────────────────────────────────────────

    /** ตัวเลือกในฟอร์ม — ป้ายตามภาษาของผู้ขอ */
    public function options(): array
    {
        $labelled = fn (array $map) => collect($map)
            ->map(fn (string $label, string $key) => ['key' => $key, 'label' => __($label)])
            ->values()
            ->all();

        return [
            'positions' => $labelled(StaffApplication::POSITIONS),
            'skills' => $labelled(StaffApplication::SKILLS),
            'regions' => $labelled(StaffApplication::REGIONS),
            'availability' => $labelled(StaffApplication::AVAILABILITY),
            'min_age' => StaffApplication::MIN_AGE,
        ];
    }

    /** ที่ผู้สมัครเห็น — ไม่มีบันทึกภายในทีมงาน และเลขบัตรเห็นแค่แบบปิดบัง */
    public function applicantPayload(StaffApplication $a): array
    {
        return [
            'id' => $a->id,
            'status' => $a->status,
            'full_name' => $a->full_name,
            'nickname' => $a->nickname,
            'phone' => $a->phone,
            'line_id' => $a->line_id,
            'birth_date' => $a->birth_date?->toDateString(),
            'province' => $a->province,
            'id_card_masked' => $a->maskedIdCard(),
            'has_id_card_image' => filled($a->id_card_image),
            'photo_url' => MediaDisk::privateUrl($a->photo),
            'positions' => $a->positions ?? [],
            'skills' => $a->skills ?? [],
            'regions' => $a->regions ?? [],
            'availability' => $a->availability,
            'experience_years' => $a->experience_years,
            'experience' => $a->experience,
            'emergency_contact_name' => $a->emergency_contact_name,
            'emergency_contact_phone' => $a->emergency_contact_phone,
            'submitted_at' => $a->submitted_at?->toISOString(),
            'reviewed_at' => $a->reviewed_at?->toISOString(),
            'review_message' => $a->review_message,
        ];
    }

    public function adminRow(StaffApplication $a, bool $detail = false): array
    {
        $row = [
            'id' => $a->id,
            'status' => $a->status,
            'full_name' => $a->full_name,
            'nickname' => $a->nickname,
            'phone' => $a->phone,
            'province' => $a->province,
            'positions' => $a->positions ?? [],
            'positions_label' => $this->positionsLabel($a),
            'regions_label' => $this->labels($a->regions, StaffApplication::REGIONS),
            'experience_years' => $a->experience_years,
            'submitted_at' => $a->submitted_at?->toISOString(),
            'reviewed_at' => $a->reviewed_at?->toISOString(),
            'user' => $a->user ? [
                'id' => $a->user->id,
                'name' => $a->user->name,
                'email' => $a->user->email,
            ] : null,
        ];

        if (! $detail) {
            return $row;
        }

        $user = $a->user;

        return $row + [
            'line_id' => $a->line_id,
            'birth_date' => $a->birth_date?->toDateString(),
            'age' => $a->birth_date?->age,
            'id_card_number' => $a->id_card_number,
            'id_card_image_url' => MediaDisk::privateUrl($a->id_card_image),
            'photo_url' => MediaDisk::privateUrl($a->photo),
            'skills_label' => $this->labels($a->skills, StaffApplication::SKILLS),
            'availability_label' => StaffApplication::AVAILABILITY[$a->availability] ?? $a->availability,
            'experience' => $a->experience,
            'emergency_contact_name' => $a->emergency_contact_name,
            'emergency_contact_phone' => $a->emergency_contact_phone,
            'consented_at' => $a->consented_at?->toISOString(),
            'review_message' => $a->review_message,
            'admin_note' => $a->admin_note,
            'reviewed_by' => $a->reviewedBy?->name,
            // ประวัติกับเรา — เคยไปทริปด้วยกันกี่ครั้ง เป็นสัญญาณที่ดีที่สุดว่ารู้จักงาน
            'customer' => $user ? [
                'phone' => $user->phone,
                'member_since' => $user->created_at?->toISOString(),
                'trips_count' => $user->bookings()->whereIn('status', ['confirmed', 'completed'])->count(),
                'is_staff' => $user->hasRole('staff'),
                'staff_day_rate' => $user->staff_day_rate !== null ? (float) $user->staff_day_rate : null,
            ] : null,
            'previous' => StaffApplication::where('user_id', $a->user_id)
                ->whereKeyNot($a->id)
                ->latest('id')
                ->get(['id', 'status', 'submitted_at', 'review_message'])
                ->map(fn (StaffApplication $p) => [
                    'id' => $p->id,
                    'status' => $p->status,
                    'submitted_at' => $p->submitted_at?->toISOString(),
                    'review_message' => $p->review_message,
                ])->all(),
        ];
    }

    // ── ภายใน ──────────────────────────────────────────────────────

    private static function staffRole(): Role
    {
        $role = Role::firstOrCreate([
            'name' => 'staff',
            'guard_name' => SpatieGuard::getDefaultName(User::class),
        ]);
        if ($role->wasRecentlyCreated) {
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        }

        return $role;
    }

    private function positionsLabel(StaffApplication $a): string
    {
        return $this->labels($a->positions, StaffApplication::POSITIONS);
    }

    /** @param  array<int, string>|null  $keys */
    private function labels(?array $keys, array $map): string
    {
        return collect($keys ?? [])->map(fn ($k) => $map[$k] ?? $k)->implode(', ');
    }

    private function storeFile(UploadedFile $file): string
    {
        $path = $file->store('staff-applications/'.date('Y/m'), MediaDisk::slipDisk());
        if (! $path) {
            throw new \Exception(__('อัปโหลดไฟล์ไม่สำเร็จ กรุณาลองใหม่อีกครั้ง'));
        }

        return $path;
    }

    /** @param  array<int, string|null>  $paths */
    private function deleteFiles(array $paths): void
    {
        $paths = array_values(array_filter($paths, fn ($p) => is_string($p) && MediaDisk::isPrivatePath($p)));
        if ($paths === []) {
            return;
        }

        try {
            Storage::disk(MediaDisk::slipDisk())->delete($paths);
        } catch (\Throwable $e) {
            Log::warning('StaffApplicationService deleteFiles failed — '.$e->getMessage());
        }
    }

    private function notifyTeam(StaffApplication $application, string $title, string $body): void
    {
        try {
            User::role(['admin', 'operator'])->each(fn (User $admin) => SmartNotification::send(
                $admin->id,
                'staff_application_new',
                $title,
                $body,
                ['staff_application_id' => $application->id, 'route' => 'admin.staff_applications'],
            ));
        } catch (\Throwable $e) {
            Log::warning('StaffApplicationService notifyTeam failed — '.$e->getMessage());
        }
    }

    private function notifyApplicant(StaffApplication $application, string $type, string $title, string $body): void
    {
        try {
            SmartNotification::send(
                $application->user_id,
                $type,
                $title,
                $body,
                ['staff_application_id' => $application->id, 'route' => 'staff_application'],
            );
        } catch (\Throwable $e) {
            Log::warning('StaffApplicationService notifyApplicant failed — '.$e->getMessage());
        }

        $this->mail->sendStaffApplicationEmail($application);
    }

    private static function clean(?string $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
