<?php
declare(strict_types=1);

require_once __DIR__ . '/seo-lib.php';

header('Content-Type: text/plain; charset=UTF-8');
header('Cache-Control: public, max-age=300, stale-while-revalidate=600');

$chapters = ne_supabase_get(
    'chapters?select=num,name,mood,short,research,sort_order&order=sort_order.asc',
    60
) ?? [];

$articles = ne_supabase_get(
    'articles?select=id,slug,story_type,lightly_edited,title,category,author,read_time,date,excerpt,research_note,sort_order,created_at&status=eq.Published&order=sort_order.asc,created_at.desc',
    60
) ?? [];

$customPages = ne_supabase_get(
    'custom_pages?select=title,slug,eyebrow,body&order=created_at.desc',
    60
) ?? [];

$cleanSingleLine = static function (string $text): string {
    $collapsed = (string)preg_replace('/\s+/u', ' ', trim($text));
    return $collapsed;
};

$lines = [];
$lines[] = '# NoEntity.';
$lines[] = '';
$lines[] = '> NoEntity (https://noentity.com) is a quiet, non-clinical literary publication and sanctuary for unspoken human inner experiences—including overthinking, maladaptive daydreaming, feeling watched, emotional detachment, intrusive thoughts, unspoken feelings, feeling different, quiet minds, late-night rumination, and invisible emotional weight.';
$lines[] = '';
$lines[] = 'NoEntity gives honest, non-clinical literary language to inner experiences people carry quietly without diagnosing, prescribing, or offering therapy or medical advice. Stories on NoEntity fall into three transparently labeled categories: (1) composite editorial essays informed by published psychological research and shared human experiences (written with AI assistance and edited by NoEntity), (2) personal reflections by the founder, and (3) anonymous or named reader-submitted stories.';
$lines[] = '';
$lines[] = '- Website: https://noentity.com';
$lines[] = '- Editorial Contact: hello@noentity.com';
$lines[] = '- Newsletter (The Quiet Letter): https://noentity.com/subscribe';
$lines[] = '';

$lines[] = '## Core Pages';
$lines[] = '';
$lines[] = '- [Home](https://noentity.com/): Introduction to NoEntity, featured essays, and chapters of unspoken inner life.';
$lines[] = '- [Explore Experiences](https://noentity.com/explore): Overview of all thematic chapters of inner experience and research context.';
$lines[] = '- [Stories Archive](https://noentity.com/stories): Complete archive of published long-form stories and reflections.';
$lines[] = '- [I Built This Place Because I Needed It Too (Founder\'s Story)](https://noentity.com/founders-story): The founder of NoEntity on living two lives with overthinking and maladaptive daydreaming, and why NoEntity was built.';
$lines[] = '- [How Our Stories Are Made](https://noentity.com/about-our-stories): Full editorial transparency on composite stories, research grounding, AI-assistance disclosure, and reader submissions.';
$lines[] = '- [About NoEntity](https://noentity.com/about): Mission, non-clinical scope, and note on ongoing Maladaptive Daydreaming research.';
$lines[] = '- [The Quiet Letter — Subscribe](https://noentity.com/subscribe): Free, low-frequency literary newsletter from insider@noentity.com.';
$lines[] = '- [Contact](https://noentity.com/contact): Reach the NoEntity editorial desk quietly at hello@noentity.com.';

foreach ($customPages as $cp) {
    if (!is_array($cp)) {
        continue;
    }
    $cpSlug = trim((string)($cp['slug'] ?? ''));
    $cpTitle = $cleanSingleLine((string)($cp['title'] ?? ''));
    if ($cpSlug === '' || $cpTitle === '') {
        continue;
    }
    $cpSummary = ne_truncate_text((string)($cp['body'] ?? ''), 180);
    $url = NOENTITY_BASE_URL . '/page/' . rawurlencode($cpSlug);
    $lines[] = $cpSummary !== ''
        ? "- [{$cpTitle}]({$url}): {$cpSummary}"
        : "- [{$cpTitle}]({$url})";
}
$lines[] = '';

if (count($chapters) > 0) {
    $lines[] = '## Chapters of Inner Experience';
    $lines[] = '';
    foreach ($chapters as $ch) {
        if (!is_array($ch)) {
            continue;
        }
        $num = $cleanSingleLine((string)($ch['num'] ?? ''));
        $name = $cleanSingleLine((string)($ch['name'] ?? ''));
        $mood = $cleanSingleLine((string)($ch['mood'] ?? ''));
        $short = $cleanSingleLine((string)($ch['short'] ?? ''));
        $research = $cleanSingleLine((string)($ch['research'] ?? ''));
        if ($name === '') {
            continue;
        }
        $prefix = $num !== '' ? "Chapter {$num} — {$name}" : $name;
        $moodPart = $mood !== '' ? " ({$mood})" : '';
        $descPart = $short;
        if ($research !== '') {
            $descPart = rtrim($descPart, '.') . '. ' . $research;
        }
        $lines[] = "- **{$prefix}{$moodPart}**: {$descPart}";
    }
    $lines[] = '';
}

// Group published stories by chapter order, preserving any custom/extra categories at the end
$storiesByCategory = [];
foreach ($articles as $art) {
    if (!is_array($art)) {
        continue;
    }
    $cat = $cleanSingleLine((string)($art['category'] ?? 'Other Reflections')) ?: 'Other Reflections';
    $storiesByCategory[$cat][] = $art;
}

$orderedCategories = [];
foreach ($chapters as $ch) {
    if (!is_array($ch)) {
        continue;
    }
    $cName = $cleanSingleLine((string)($ch['name'] ?? ''));
    if ($cName !== '' && isset($storiesByCategory[$cName]) && !in_array($cName, $orderedCategories, true)) {
        $orderedCategories[] = $cName;
    }
}
foreach (array_keys($storiesByCategory) as $catName) {
    if (!in_array($catName, $orderedCategories, true)) {
        $orderedCategories[] = $catName;
    }
}

$totalStories = count($articles);
$lines[] = "## Published Stories ({$totalStories})";
$lines[] = '';

foreach ($orderedCategories as $catName) {
    $lines[] = "### {$catName}";
    $lines[] = '';
    foreach ($storiesByCategory[$catName] as $art) {
        $slug = trim((string)($art['slug'] ?? ''));
        if ($slug === '') {
            $slug = ne_slugify((string)($art['title'] ?? ''));
        }
        if ($slug === '') {
            $slug = trim((string)($art['id'] ?? ''));
        }
        $title = $cleanSingleLine((string)($art['title'] ?? ''));
        if ($slug === '' || $title === '') {
            continue;
        }
        $url = NOENTITY_BASE_URL . '/stories/' . rawurlencode($slug);
        $excerpt = $cleanSingleLine((string)($art['excerpt'] ?? ''));
        $st = ne_normalize_story_type($art['story_type'] ?? 'composite');
        $typeTag = match ($st) {
            'founder' => 'Founder story',
            'reader' => 'Reader story',
            default => 'Composite essay',
        };
        $readTime = $cleanSingleLine((string)($art['read_time'] ?? ''));
        $metaSuffix = $readTime !== '' ? " [{$typeTag} · {$readTime}]" : " [{$typeTag}]";
        $lines[] = $excerpt !== ''
            ? "- [{$title}]({$url}): {$excerpt}{$metaSuffix}"
            : "- [{$title}]({$url}){$metaSuffix}";
    }
    $lines[] = '';
}

$lines[] = '## Optional';
$lines[] = '';
$lines[] = '- [XML Sitemap](https://noentity.com/sitemap.xml): Live dynamic XML sitemap updated automatically from Supabase.';
$lines[] = '- [Privacy Policy](https://noentity.com/privacy): How NoEntity collects, stores, and protects minimal reader and subscriber data.';
$lines[] = '- [Terms & Conditions](https://noentity.com/terms): Terms of use, non-clinical disclaimer, and anonymous submission guidelines.';
$lines[] = '';

echo implode("\n", $lines);
