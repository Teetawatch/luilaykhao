<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * `@import` ใน <style> ต้องมาก่อนกฎ CSS ทุกข้อ — วางกฎไว้ก่อนแม้บรรทัดเดียว
 * เบราว์เซอร์จะทิ้ง @import นั้นเงียบ ๆ ไม่มี error ตอน build แล้วหน้าแอดมินทั้งหน้า
 * เสียสไตล์ (admin-shared.css หาย: ปุ่ม/หัวหน้า/ช่องค้นหาเปลือย) — เกิดซ้ำหลายครั้ง
 * จากการเติม CSS ไว้ต่อท้าย `<style scoped>` ทันที
 */
class VueStyleImportOrderTest extends TestCase
{
    public function test_style_imports_come_before_any_css_rule(): void
    {
        $root = dirname(__DIR__, 2).'/resources/js';
        $offenders = [];

        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root));
        foreach ($files as $file) {
            if ($file->getExtension() !== 'vue') {
                continue;
            }
            $source = file_get_contents($file->getPathname());
            preg_match_all('/<style[^>]*>(.*?)<\/style>/s', $source, $blocks);

            foreach ($blocks[1] as $css) {
                $css = preg_replace('/\/\*.*?\*\//s', '', $css);
                $seenRule = false;
                foreach (preg_split('/(?<=;)|(?<=\})/', $css) as $statement) {
                    $statement = trim($statement);
                    if ($statement === '') {
                        continue;
                    }
                    if (str_starts_with($statement, '@import') || str_starts_with($statement, '@charset')) {
                        if ($seenRule) {
                            $offenders[] = str_replace($root.'/', '', $file->getPathname());
                        }

                        continue;
                    }
                    $seenRule = true;
                }
            }
        }

        $this->assertSame([], array_values(array_unique($offenders)),
            'ย้าย @import ขึ้นไปบรรทัดแรกของ <style> (ก่อนกฎ CSS ใด ๆ) ในไฟล์เหล่านี้');
    }
}
