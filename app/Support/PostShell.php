<?php

namespace App\Support;

use App\Models\TripPost;

/**
 * หน้าโพสต์เดี่ยวในฟีดนักเดินทาง (/feed/{id}) — หาโพสต์ครั้งเดียวใน route
 * แล้วส่งให้ทั้ง <head> (SeoMeta) และ body (partials/boot-post) ใช้ร่วมกัน
 * ลิงก์เรื่องเล่าที่แชร์ลง LINE/Facebook จะได้ขึ้นรูปปก + หัวข้อจริง
 */
class PostShell
{
    public static function forPath(string $path): ?TripPost
    {
        if (! preg_match('#^/feed/(\d+)$#', '/'.trim($path, '/'), $matches)) {
            return null;
        }

        return TripPost::published()
            ->with(['user:id,name,nickname,avatar', 'trip:id,slug,title,province'])
            ->find((int) $matches[1]);
    }

    /** หัวเรื่องของโพสต์ — เรื่องเล่าใช้หัวข้อ โพสต์สั้นใช้ "ชื่อคน · ทริป" */
    public static function heading(TripPost $post): string
    {
        if ($post->isStory() && filled($post->title)) {
            return (string) $post->title;
        }

        return SiteLocale::text('{name} เล่าทริป {trip}', [
            'name' => self::authorName($post),
            'trip' => (string) $post->trip?->tr('title'),
        ]);
    }

    public static function authorName(TripPost $post): string
    {
        return (string) ($post->user?->nickname ?: $post->user?->name ?: SiteLocale::text('นักเดินทาง'));
    }

    /**
     * ย่อหน้าของโพสต์ตามลำดับ — เรื่องเล่า = บล็อกข้อความ, โพสต์สั้น = แคปชัน
     *
     * @return list<string>
     */
    public static function paragraphs(TripPost $post): array
    {
        if (! $post->isStory()) {
            return array_values(array_filter([trim((string) $post->caption)]));
        }

        return collect($post->blocks ?? [])
            ->where('type', 'text')
            ->pluck('text')
            ->map(fn ($text) => trim((string) $text))
            ->filter()
            ->values()
            ->all();
    }
}
