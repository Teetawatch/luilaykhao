<?php

namespace Tests\Unit;

use App\Support\Agora\RtcToken;
use PHPUnit\Framework\TestCase;

/**
 * ค่าที่คาดหวังมาจากเทสต์ของ Agora เอง (AgoraIO/Tools php/test/AccessToken2Test.php
 * test_build_ServiceRtc / _uid_0) — ถ้าไบต์ไหนเพี้ยน เซิร์ฟเวอร์ Agora จะไม่รับ token
 */
class AgoraRtcTokenTest extends TestCase
{
    private const APP_ID = '970CA35de60c44645bbae8a215061b33';

    private const CERT = '5CFd2fd1755d40ecb72977518be15d3b';

    private const CHANNEL = '7d72365eb983485397e3e3f9d460bdda';

    public function test_matches_agora_reference_token(): void
    {
        $token = RtcToken::build(self::APP_ID, self::CERT, self::CHANNEL, 2882341273, 600, publisher: false, issueTs: 1111111, salt: 1);

        $this->assertSame(
            '007eJxTYBBbsMMnKq7p9Hf/HcIX5kce9b518kCiQgSr5Zrp4X1Tu6UUGCzNDZwdjU1TUs0Mkk1MzExMk5ISUy0SjQxNDcwMk4yN3b8IMEQwMTAwMoAwBIL4CgzmKeZGxmamqUmWFsYmFqbGluapxqnGaZYpJmYGSSkpiVwMRhYWRsYmhkbmxgDCaiTj',
            $token,
        );
    }

    public function test_uid_zero_matches_agora_reference_token(): void
    {
        $token = RtcToken::build(self::APP_ID, self::CERT, self::CHANNEL, 0, 600, publisher: false, issueTs: 1111111, salt: 1);

        $this->assertSame(
            '007eJxTYLhzZP08Lxa1Pg57+TcXb/3cZ3wi4V6kbpbOog0G2dOYk20UGCzNDZwdjU1TUs0Mkk1MzExMk5ISUy0SjQxNDcwMk4yN3b8IMEQwMTAwMoAwBIL4CgzmKeZGxmamqUmWFsYmFqbGluapxqnGaZYpJmYGSSkpiQwMADacImo=',
            $token,
        );
    }

    public function test_bad_credentials_give_no_token(): void
    {
        $this->assertSame('', RtcToken::build('not-an-id', self::CERT, self::CHANNEL, 1, 600));
    }
}
