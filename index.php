<?php

declare(strict_types=1);

// Minimal Japanese site that lists MCP servers from the official registry API.
// Falls back to bundled sample data when the registry is unreachable.

const REGISTRY_URL = 'https://registry.modelcontextprotocol.io/v0/servers';
const USER_AGENT = 'Awesome-MCP-Servers-JP/1.0 (+https://mcpservers.org/)';

function fetchRegistryData(string $url): array
{
    $response = null;
    $statusCode = null;
    $error = null;

    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => [
                'Accept: application/json',
                'User-Agent: ' . USER_AGENT,
            ],
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 10,
        ]);

        $response = curl_exec($ch);
        $statusCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        if ($response === false) {
            $error = curl_error($ch);
        }
        curl_close($ch);
    } else {
        $context = stream_context_create([
            'http' => [
                'header' => [
                    'Accept: application/json',
                    'User-Agent: ' . USER_AGENT,
                ],
                'timeout' => 10,
            ],
        ]);

        $response = @file_get_contents($url, false, $context);
        if (isset($http_response_header)) {
            foreach ($http_response_header as $headerLine) {
                if (stripos($headerLine, 'HTTP/') === 0) {
                    $parts = explode(' ', $headerLine);
                    $statusCode = (int)($parts[1] ?? 0);
                }
            }
        }

        if ($response === false) {
            $error = 'ファイルストリームでの取得に失敗しました。';
        }
    }

    if ($response === null || $response === false || ($statusCode !== null && $statusCode >= 400)) {
        $statusMessage = $statusCode ? "HTTPステータス {$statusCode}" : 'HTTPステータス不明';
        throw new RuntimeException("レジストリ取得に失敗しました ({$statusMessage}): {$error}");
    }

    $data = json_decode($response, true, 512, JSON_THROW_ON_ERROR);
    return $data;
}

function extractFromNested(array $server, array $keys): mixed
{
    foreach ($keys as $key) {
        if (array_key_exists($key, $server) && $server[$key] !== null && $server[$key] !== '') {
            return $server[$key];
        }
    }

    foreach (['metadata', 'info', 'details'] as $containerKey) {
        if (isset($server[$containerKey]) && is_array($server[$containerKey])) {
            foreach ($keys as $key) {
                if (array_key_exists($key, $server[$containerKey]) && $server[$containerKey][$key] !== null && $server[$containerKey][$key] !== '') {
                    return $server[$containerKey][$key];
                }
            }
        }
    }

    return null;
}

function normalizeTags(array $server): array
{
    $candidates = extractFromNested($server, ['tags', 'topics', 'categories', 'keywords']);

    if ($candidates === null) {
        return [];
    }

    if (is_string($candidates)) {
        $candidates = array_map('trim', explode(',', $candidates));
    }

    $filtered = array_filter(array_map('strval', (array) $candidates), fn($tag) => $tag !== '');
    return array_values(array_unique($filtered));
}

function detectLanguage(array $server): ?string
{
    $language = extractFromNested($server, ['language']);
    if (!empty($language)) {
        return (string) $language;
    }

    $languages = extractFromNested($server, ['languages']);
    if (is_array($languages) && !empty($languages)) {
        $first = $languages[0];
        if (is_array($first) && isset($first['name'])) {
            return (string) $first['name'];
        }
        return (string) $first;
    }

    return null;
}

function detectHomepage(array $server): ?string
{
    $links = extractFromNested($server, ['links']);
    if (!is_array($links)) {
        $links = [];
    }

    foreach (['homepage', 'website', 'url', 'link', 'site'] as $key) {
        $value = extractFromNested($server, [$key]);
        if (!empty($value) && filter_var($value, FILTER_VALIDATE_URL)) {
            return (string) $value;
        }

        if (!empty($links[$key]) && filter_var($links[$key], FILTER_VALIDATE_URL)) {
            return (string) $links[$key];
        }
    }

    return null;
}

function detectRepository(array $server): ?string
{
    $links = extractFromNested($server, ['links']);
    if (!is_array($links)) {
        $links = [];
    }

    foreach (['repository', 'source', 'repo', 'github', 'git'] as $key) {
        $value = extractFromNested($server, [$key]);
        if (!empty($value)) {
            return (string) $value;
        }

        if (!empty($links[$key])) {
            return (string) $links[$key];
        }
    }

    if (!empty($links['repository'])) {
        return (string) $links['repository'];
    }

    return null;
}

function detectName(array $server): string
{
    $name = extractFromNested($server, ['name', 'title', 'display_name', 'displayName']);
    return $name ? (string) $name : ((string) ($server['id'] ?? '名称未設定'));
}

function detectDescription(array $server): string
{
    $description = extractFromNested($server, ['description', 'summary', 'details']);
    return $description ? (string) $description : '説明が登録されていません。';
}

function getFallbackServers(): array
{
    return [
        [
            'name' => 'GitHub Actions MCP',
            'description' => 'GitHub Actionsのワークフローやジョブ情報を取得するMCPサーバー。',
            'language' => 'TypeScript',
            'repository' => 'https://github.com/modelcontextprotocol/servers/tree/main/github-actions',
            'homepage' => 'https://modelcontextprotocol.io/',
            'tags' => ['github', 'ci', 'devops'],
            'license' => 'MIT',
            'maintainer' => 'Model Context Protocol Team',
        ],
        [
            'name' => 'Weather MCP',
            'description' => 'Open-Meteoを利用して地域の天気予報を返すシンプルなサーバー。',
            'language' => 'Python',
            'repository' => 'https://github.com/modelcontextprotocol/servers/tree/main/weather',
            'homepage' => 'https://open-meteo.com/',
            'tags' => ['weather', 'forecast', 'api'],
            'license' => 'Apache-2.0',
            'maintainer' => 'Model Context Protocol Team',
        ],
        [
            'name' => 'Slack MCP',
            'description' => 'Slackのチャンネルやメッセージと連携するMCPサーバー。',
            'language' => 'Go',
            'repository' => 'https://github.com/modelcontextprotocol/servers/tree/main/slack',
            'homepage' => 'https://api.slack.com/',
            'tags' => ['slack', 'chat', 'productivity'],
            'license' => 'MIT',
            'maintainer' => 'Model Context Protocol Team',
        ],
    ];
}

$errorMessage = null;
$registryData = [];
$servers = [];
$usingFallback = false;

try {
    $registryData = fetchRegistryData(REGISTRY_URL);
    $servers = $registryData['servers'] ?? $registryData;
    if (!is_array($servers)) {
        throw new RuntimeException('サーバー一覧のフォーマットが不明です。');
    }
} catch (Throwable $e) {
    $errorMessage = $e->getMessage();
    $servers = getFallbackServers();
    $usingFallback = true;
}

$languages = [];
$allTags = [];
foreach ($servers as $server) {
    if ($language = detectLanguage($server)) {
        $languages[] = $language;
    }
    $allTags = array_merge($allTags, normalizeTags($server));
}

$languages = array_values(array_unique(array_filter($languages)));
sort($languages, SORT_NATURAL | SORT_FLAG_CASE);

$allTags = array_values(array_unique(array_filter($allTags)));
sort($allTags, SORT_NATURAL | SORT_FLAG_CASE);

function e(?string $value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function renderTags(array $tags): string
{
    if (empty($tags)) {
        return '<span class="tag muted">タグなし</span>';
    }

    $html = '';
    foreach ($tags as $tag) {
        $html .= '<span class="tag">' . e($tag) . '</span>';
    }
    return $html;
}

?>
<!DOCTYPE html>
<html lang="ja">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Awesome MCP Servers 日本語版</title>
    <link rel="stylesheet" href="assets/style.css">
</head>
<body>
    <header class="hero">
        <div class="container">
            <p class="eyebrow">Model Context Protocol</p>
            <h1>Awesome MCP Servers (日本語)</h1>
            <p class="lede">公式レジストリ (<code>registry.modelcontextprotocol.io</code>) からMCP Serverを検索できます。目的に合うサーバーを名前・説明・タグ・言語で絞り込みましょう。</p>
            <div class="status-line">
                <span class="pill">取得元: <?= $usingFallback ? 'サンプルデータ (オフライン表示)' : 'ライブレジストリ' ?></span>
                <span class="pill neutral">サーバー数: <?= count($servers) ?></span>
                <?php if ($errorMessage): ?>
                    <span class="pill error">取得エラー: <?= e($errorMessage) ?></span>
                <?php endif; ?>
            </div>
        </div>
    </header>

    <main class="container">
        <section class="filters">
            <div class="field">
                <label for="keyword">キーワード検索</label>
                <input type="search" id="keyword" placeholder="名前・説明・タグを検索" aria-label="キーワード検索">
            </div>
            <div class="field">
                <label for="language-filter">言語</label>
                <select id="language-filter">
                    <option value="">すべて</option>
                    <?php foreach ($languages as $language): ?>
                        <option value="<?= e($language) ?>"><?= e($language) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="field">
                <label for="tag-filter">タグ</label>
                <select id="tag-filter">
                    <option value="">すべて</option>
                    <?php foreach ($allTags as $tag): ?>
                        <option value="<?= e($tag) ?>"><?= e($tag) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="field stats">
                <span id="result-count"><?= count($servers) ?>件を表示中</span>
            </div>
        </section>

        <section class="grid" id="server-grid">
            <?php foreach ($servers as $server): ?>
                <?php
                $name = detectName($server);
                $description = detectDescription($server);
                $language = detectLanguage($server) ?? '不明';
                $homepage = detectHomepage($server);
                $repo = detectRepository($server);
                $tags = normalizeTags($server);
                $maintainer = extractFromNested($server, ['maintainer', 'author', 'owner', 'publisher', 'developer']);
                $license = extractFromNested($server, ['license']);
                $keywords = strtolower($name . ' ' . $description . ' ' . implode(' ', $tags) . ' ' . $language);
                $tagString = implode(',', $tags);
                ?>
                <article class="card server-card" data-keywords="<?= e($keywords) ?>" data-language="<?= e($language) ?>" data-tags="<?= e($tagString) ?>">
                    <div class="card-header">
                        <h2><?= e($name) ?></h2>
                        <span class="pill outlined"><?= e($language) ?></span>
                    </div>
                    <p class="description"><?= e($description) ?></p>
                    <div class="meta">
                        <?php if ($maintainer): ?>
                            <div class="meta-item">👤 <?= e($maintainer) ?></div>
                        <?php endif; ?>
                        <?php if ($license): ?>
                            <div class="meta-item">📄 <?= e($license) ?></div>
                        <?php endif; ?>
                    </div>
                    <div class="links">
                        <?php if ($homepage): ?>
                            <a class="button" href="<?= e($homepage) ?>" target="_blank" rel="noopener noreferrer">🧭 ホーム</a>
                        <?php endif; ?>
                        <?php if ($repo): ?>
                            <a class="button secondary" href="<?= e($repo) ?>" target="_blank" rel="noopener noreferrer">💻 リポジトリ</a>
                        <?php endif; ?>
                    </div>
                    <div class="tags">
                        <?= renderTags($tags) ?>
                    </div>
                </article>
            <?php endforeach; ?>
        </section>

        <div id="empty-state" class="empty hidden">
            <p>条件に一致するサーバーが見つかりませんでした。</p>
            <p class="muted">キーワードや絞り込み条件を変更して再検索してください。</p>
        </div>
    </main>

    <footer class="footer">
        <div class="container">
            <p>データソース: <code><?= e(REGISTRY_URL) ?></code></p>
            <p class="muted">本サイトは「Awesome MCP Servers」の日本語版サンプルです。Model Context Protocolの最新情報は公式レジストリをご確認ください。</p>
        </div>
    </footer>

    <script>
        const searchInput = document.getElementById('keyword');
        const languageFilter = document.getElementById('language-filter');
        const tagFilter = document.getElementById('tag-filter');
        const cards = Array.from(document.querySelectorAll('.server-card'));
        const resultCount = document.getElementById('result-count');
        const emptyState = document.getElementById('empty-state');

        function applyFilters() {
            const keyword = searchInput.value.trim().toLowerCase();
            const language = languageFilter.value;
            const tag = tagFilter.value;
            let visibleCount = 0;

            cards.forEach((card) => {
                const cardKeywords = card.dataset.keywords;
                const cardLanguage = card.dataset.language;
                const cardTags = card.dataset.tags.split(',').filter(Boolean);

                const matchKeyword = !keyword || cardKeywords.includes(keyword);
                const matchLanguage = !language || cardLanguage === language;
                const matchTag = !tag || cardTags.includes(tag);

                const isVisible = matchKeyword && matchLanguage && matchTag;
                card.classList.toggle('hidden', !isVisible);
                if (isVisible) visibleCount += 1;
            });

            resultCount.textContent = `${visibleCount}件を表示中`;
            emptyState.classList.toggle('hidden', visibleCount !== 0);
        }

        [searchInput, languageFilter, tagFilter].forEach((el) => {
            el.addEventListener('input', applyFilters);
            el.addEventListener('change', applyFilters);
        });

        // 初期表示でソート順を安定させるため、名称でソート
        cards
            .sort((a, b) => a.querySelector('h2').textContent.localeCompare(b.querySelector('h2').textContent))
            .forEach((card) => document.getElementById('server-grid').appendChild(card));

        applyFilters();
    </script>
</body>
</html>
