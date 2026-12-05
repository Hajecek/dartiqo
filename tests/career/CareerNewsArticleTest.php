<?php

declare(strict_types=1);

use App\Career\Engine\NewsArticleWriter;

const USER_NEWS = 900200;

test('články: bez klíče AI vrací ai_unavailable, uložený článek se čte z DB i v přehledu zpráv', function (): void {
    $c = newCareer(USER_NEWS);
    $career = row($c['id']);
    $news = engine()->queries->news($career);
    ok($news !== [], 'kariéra má zprávu o startu');
    same(null, $news[0]['article']);

    $writer = new NewsArticleWriter(career_db());
    $key = getenv('ANTHROPIC_API_KEY');
    putenv('ANTHROPIC_API_KEY=');
    try {
        throws(fn () => $writer->article($career, $news[0]['id']), 'ai_unavailable');
    } finally {
        putenv($key === false ? 'ANTHROPIC_API_KEY' : 'ANTHROPIC_API_KEY=' . $key);
    }
    throws(fn () => $writer->article($career, 999999999), 'not_found');

    career_db()->insert('career_news_articles', [
        'news_id' => $news[0]['id'], 'career_id' => (int) $career['id'], 'kicker' => 'Kariéra', 'headline' => 'Nový příběh začíná',
        'lede' => 'Perex.', 'paragraphs' => json_encode(['První.', 'Druhý.']), 'quote_text' => 'Těším se.', 'quote_by' => 'Test Hráč',
        'caption' => 'Hala.', 'scene' => 'arena', 'subject' => null, 'model' => 'test',
    ]);
    $article = $writer->article($career, $news[0]['id']);
    same('Nový příběh začíná', $article['headline']);
    same(['První.', 'Druhý.'], $article['paragraphs']);
    same(['text' => 'Těším se.', 'by' => 'Test Hráč'], $article['quote']);
    same('Nový příběh začíná', engine()->queries->news($career)[0]['article']['headline']);
});
