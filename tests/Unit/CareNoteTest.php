<?php

namespace Tests\Unit;

use App\Support\CareNote;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class CareNoteTest extends TestCase
{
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
}
