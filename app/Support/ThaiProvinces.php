<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * 77 จังหวัดของไทย — คีย์ภาษาอังกฤษคงที่ (เก็บใน trips.province), ชื่อสามภาษา
 * และภาคตามระบบ 6 ภาคของราชบัณฑิตยสถาน (คีย์เดียวกับ Place::REGIONS) ใช้กรอง
 * "เลือกตามจังหวัด" บนหน้ารวมทริป และเติมภาคให้ทริปที่แอดมินยังไม่ได้เลือก
 *
 * ชื่อที่แสดงเลือกตามภาษาของ request ผ่าน {@see label()} — ไม่ต้องผ่าน lang/*.json
 */
class ThaiProvinces
{
    /** key => [ไทย, อังกฤษ, จีน, ภาค] */
    public const ALL = [
        // ภาคเหนือ
        'chiang-mai' => ['เชียงใหม่', 'Chiang Mai', '清迈', 'north'],
        'chiang-rai' => ['เชียงราย', 'Chiang Rai', '清莱', 'north'],
        'lampang' => ['ลำปาง', 'Lampang', '南邦', 'north'],
        'lamphun' => ['ลำพูน', 'Lamphun', '南奔', 'north'],
        'mae-hong-son' => ['แม่ฮ่องสอน', 'Mae Hong Son', '夜丰颂', 'north'],
        'nan' => ['น่าน', 'Nan', '难府', 'north'],
        'phayao' => ['พะเยา', 'Phayao', '帕尧', 'north'],
        'phrae' => ['แพร่', 'Phrae', '帕府', 'north'],
        'uttaradit' => ['อุตรดิตถ์', 'Uttaradit', '程逸', 'north'],
        // ภาคกลาง
        'bangkok' => ['กรุงเทพมหานคร', 'Bangkok', '曼谷', 'central'],
        'ang-thong' => ['อ่างทอง', 'Ang Thong', '红统', 'central'],
        'ayutthaya' => ['พระนครศรีอยุธยา', 'Ayutthaya', '大城', 'central'],
        'chai-nat' => ['ชัยนาท', 'Chai Nat', '猜纳', 'central'],
        'kamphaeng-phet' => ['กำแพงเพชร', 'Kamphaeng Phet', '甘烹碧', 'central'],
        'lopburi' => ['ลพบุรี', 'Lopburi', '华富里', 'central'],
        'nakhon-nayok' => ['นครนายก', 'Nakhon Nayok', '那空那育', 'central'],
        'nakhon-pathom' => ['นครปฐม', 'Nakhon Pathom', '佛统', 'central'],
        'nakhon-sawan' => ['นครสวรรค์', 'Nakhon Sawan', '北榄坡', 'central'],
        'nonthaburi' => ['นนทบุรี', 'Nonthaburi', '暖武里', 'central'],
        'pathum-thani' => ['ปทุมธานี', 'Pathum Thani', '巴吞他尼', 'central'],
        'phetchabun' => ['เพชรบูรณ์', 'Phetchabun', '碧差汶', 'central'],
        'phichit' => ['พิจิตร', 'Phichit', '披集', 'central'],
        'phitsanulok' => ['พิษณุโลก', 'Phitsanulok', '彭世洛', 'central'],
        'samut-prakan' => ['สมุทรปราการ', 'Samut Prakan', '北榄', 'central'],
        'samut-sakhon' => ['สมุทรสาคร', 'Samut Sakhon', '龙仔厝', 'central'],
        'samut-songkhram' => ['สมุทรสงคราม', 'Samut Songkhram', '夜功', 'central'],
        'saraburi' => ['สระบุรี', 'Saraburi', '北标', 'central'],
        'sing-buri' => ['สิงห์บุรี', 'Sing Buri', '信武里', 'central'],
        'sukhothai' => ['สุโขทัย', 'Sukhothai', '素可泰', 'central'],
        'suphan-buri' => ['สุพรรณบุรี', 'Suphan Buri', '素攀武里', 'central'],
        'uthai-thani' => ['อุทัยธานี', 'Uthai Thani', '乌泰他尼', 'central'],
        // ภาคตะวันออก
        'chachoengsao' => ['ฉะเชิงเทรา', 'Chachoengsao', '北柳', 'east'],
        'chanthaburi' => ['จันทบุรี', 'Chanthaburi', '尖竹汶', 'east'],
        'chonburi' => ['ชลบุรี', 'Chonburi', '春武里', 'east'],
        'prachinburi' => ['ปราจีนบุรี', 'Prachinburi', '巴真武里', 'east'],
        'rayong' => ['ระยอง', 'Rayong', '罗勇', 'east'],
        'sa-kaeo' => ['สระแก้ว', 'Sa Kaeo', '沙缴', 'east'],
        'trat' => ['ตราด', 'Trat', '达叻', 'east'],
        // ภาคตะวันตก
        'kanchanaburi' => ['กาญจนบุรี', 'Kanchanaburi', '北碧', 'west'],
        'phetchaburi' => ['เพชรบุรี', 'Phetchaburi', '佛丕', 'west'],
        'prachuap-khiri-khan' => ['ประจวบคีรีขันธ์', 'Prachuap Khiri Khan', '巴蜀', 'west'],
        'ratchaburi' => ['ราชบุรี', 'Ratchaburi', '叻丕', 'west'],
        'tak' => ['ตาก', 'Tak', '达府', 'west'],
        // ภาคอีสาน
        'amnat-charoen' => ['อำนาจเจริญ', 'Amnat Charoen', '安纳乍伦', 'northeast'],
        'bueng-kan' => ['บึงกาฬ', 'Bueng Kan', '汶干', 'northeast'],
        'buriram' => ['บุรีรัมย์', 'Buriram', '武里南', 'northeast'],
        'chaiyaphum' => ['ชัยภูมิ', 'Chaiyaphum', '猜也蓬', 'northeast'],
        'kalasin' => ['กาฬสินธุ์', 'Kalasin', '加拉信', 'northeast'],
        'khon-kaen' => ['ขอนแก่น', 'Khon Kaen', '孔敬', 'northeast'],
        'loei' => ['เลย', 'Loei', '黎府', 'northeast'],
        'maha-sarakham' => ['มหาสารคาม', 'Maha Sarakham', '玛哈沙拉堪', 'northeast'],
        'mukdahan' => ['มุกดาหาร', 'Mukdahan', '莫达汉', 'northeast'],
        'nakhon-phanom' => ['นครพนม', 'Nakhon Phanom', '那空帕农', 'northeast'],
        'nakhon-ratchasima' => ['นครราชสีมา', 'Nakhon Ratchasima', '呵叻', 'northeast'],
        'nong-bua-lamphu' => ['หนองบัวลำภู', 'Nong Bua Lamphu', '廊莫那浦', 'northeast'],
        'nong-khai' => ['หนองคาย', 'Nong Khai', '廊开', 'northeast'],
        'roi-et' => ['ร้อยเอ็ด', 'Roi Et', '黎逸', 'northeast'],
        'sakon-nakhon' => ['สกลนคร', 'Sakon Nakhon', '沙功那空', 'northeast'],
        'sisaket' => ['ศรีสะเกษ', 'Sisaket', '四色菊', 'northeast'],
        'surin' => ['สุรินทร์', 'Surin', '素林', 'northeast'],
        'ubon-ratchathani' => ['อุบลราชธานี', 'Ubon Ratchathani', '乌汶', 'northeast'],
        'udon-thani' => ['อุดรธานี', 'Udon Thani', '乌隆', 'northeast'],
        'yasothon' => ['ยโสธร', 'Yasothon', '益梭通', 'northeast'],
        // ภาคใต้
        'chumphon' => ['ชุมพร', 'Chumphon', '春蓬', 'south'],
        'krabi' => ['กระบี่', 'Krabi', '甲米', 'south'],
        'nakhon-si-thammarat' => ['นครศรีธรรมราช', 'Nakhon Si Thammarat', '洛坤', 'south'],
        'narathiwat' => ['นราธิวาส', 'Narathiwat', '陶公', 'south'],
        'pattani' => ['ปัตตานี', 'Pattani', '北大年', 'south'],
        'phang-nga' => ['พังงา', 'Phang Nga', '攀牙', 'south'],
        'phatthalung' => ['พัทลุง', 'Phatthalung', '博他仑', 'south'],
        'phuket' => ['ภูเก็ต', 'Phuket', '普吉', 'south'],
        'ranong' => ['ระนอง', 'Ranong', '拉廊', 'south'],
        'satun' => ['สตูล', 'Satun', '沙敦', 'south'],
        'songkhla' => ['สงขลา', 'Songkhla', '宋卡', 'south'],
        'surat-thani' => ['สุราษฎร์ธานี', 'Surat Thani', '素叻他尼', 'south'],
        'trang' => ['ตรัง', 'Trang', '董里', 'south'],
        'yala' => ['ยะลา', 'Yala', '惹拉', 'south'],
    ];

    /**
     * ชื่อเล่น/คำย่อที่แอดมินพิมพ์ในช่อง "สถานที่" บ่อย ๆ — ใช้เดาจังหวัดเท่านั้น
     * (ชื่อเต็มกับชื่ออังกฤษถูกเทียบให้อยู่แล้ว)
     */
    private const ALIASES = [
        'กรุงเทพ' => 'bangkok',
        'กทม' => 'bangkok',
        'อยุธยา' => 'ayutthaya',
        'โคราช' => 'nakhon-ratchasima',
        'สุราษฎร์' => 'surat-thani',
        'สุราษ' => 'surat-thani',
        'ประจวบ' => 'prachuap-khiri-khan',
        'หัวหิน' => 'prachuap-khiri-khan',
        'พัทยา' => 'chonburi',
        'เกาะช้าง' => 'trat',
        'เกาะกูด' => 'trat',
        'เกาะเสม็ด' => 'rayong',
        'เกาะสมุย' => 'surat-thani',
        'เกาะพะงัน' => 'surat-thani',
        'เกาะเต่า' => 'surat-thani',
        'เขาสก' => 'surat-thani',
        'เกาะพีพี' => 'krabi',
        'เกาะลันตา' => 'krabi',
        'สิมิลัน' => 'phang-nga',
        'เกาะหลีเป๊ะ' => 'satun',
        'ปาย' => 'mae-hong-son',
        'ดอยอินทนนท์' => 'chiang-mai',
        'ดอยหลวงเชียงดาว' => 'chiang-mai',
        'เชียงดาว' => 'chiang-mai',
        'ภูกระดึง' => 'loei',
        'ภูเรือ' => 'loei',
        'เชียงคาน' => 'loei',
        'เขาค้อ' => 'phetchabun',
        'ภูทับเบิก' => 'phetchabun',
        'เขาใหญ่' => 'nakhon-ratchasima',
        'ทองผาภูมิ' => 'kanchanaburi',
        'ทีลอซู' => 'tak',
        'อุ้มผาง' => 'tak',
        'ภูชี้ฟ้า' => 'chiang-rai',
        'ดอยแม่สลอง' => 'chiang-rai',
        'แก่งกระจาน' => 'phetchaburi',
        'Pai' => 'mae-hong-son',
        'Koh Samui' => 'surat-thani',
        'Pattaya' => 'chonburi',
        'Hua Hin' => 'prachuap-khiri-khan',
        'Korat' => 'nakhon-ratchasima',
    ];

    public static function exists(?string $key): bool
    {
        return $key !== null && isset(self::ALL[$key]);
    }

    public static function region(?string $key): ?string
    {
        return self::exists($key) ? self::ALL[$key][3] : null;
    }

    /** ชื่อจังหวัดภาษาไทย (ค่าที่ใช้เทียบ/เก็บ) */
    public static function thai(?string $key): ?string
    {
        return self::exists($key) ? self::ALL[$key][0] : null;
    }

    /** ชื่อจังหวัดตามภาษาของ request — /en ได้อังกฤษ, /zh ได้จีน, นอกนั้นไทย */
    public static function label(?string $key): ?string
    {
        if (! self::exists($key)) {
            return null;
        }
        [$th, $en, $zh] = self::ALL[$key];

        return match (true) {
            AppLocale::isChinese() => $zh,
            AppLocale::isEnglish() => $en,
            default => $th,
        };
    }

    /**
     * เดาจังหวัดจากข้อความอิสระ ("ดอยอินทนนท์ เชียงใหม่", "Koh Samui") — เจอชื่อที่ยาวที่สุดก่อน
     * จะได้ไม่จับ "นครนายก" ผิดเป็นชื่อที่สั้นกว่าที่บังเอิญซ้อนอยู่. ไม่เจอ = null
     */
    public static function detect(?string $text): ?string
    {
        $text = trim((string) $text);
        if ($text === '') {
            return null;
        }

        $candidates = [];
        foreach (self::ALL as $key => [$th, $en]) {
            $candidates[$th] = $key;
            $candidates[$en] = $key;
        }
        foreach (self::ALIASES as $alias => $key) {
            $candidates[$alias] = $key;
        }
        uksort($candidates, fn ($a, $b) => mb_strlen($b) <=> mb_strlen($a));

        $lower = Str::lower($text);
        foreach ($candidates as $needle => $key) {
            if (str_contains($lower, Str::lower($needle))) {
                return $key;
            }
        }

        return null;
    }

    /**
     * รายการทั้งหมดสำหรับฟอร์ม (แอดมิน) — เรียงตามภาค แล้วตามชื่อไทย
     *
     * @return list<array{key: string, label: string, name_th: string, region: string}>
     */
    public static function options(): array
    {
        return collect(self::ALL)
            ->map(fn ($row, $key) => [
                'key' => $key,
                'label' => self::label($key),
                'name_th' => $row[0],
                'region' => $row[3],
            ])
            ->sortBy(fn ($row) => $row['region'].'|'.$row['name_th'])
            ->values()
            ->all();
    }
}
