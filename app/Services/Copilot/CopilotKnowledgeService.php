<?php

namespace App\Services\Copilot;

use Illuminate\Support\Str;

class CopilotKnowledgeService
{
    /** @var list<array{source: string, text: string, tokens: list<string>}>|null */
    protected ?array $chunks = null;

    /**
     * @return list<array{source: string, excerpt: string, score: float}>
     */
    public function search(string $query, ?array $pageContext = null, int $limit = 5): array
    {
        $this->loadChunks();

        $terms = $this->tokenize($query);
        if ($pageContext) {
            $topic = $pageContext['page_hint']['topic'] ?? null;
            if ($topic) {
                $terms = array_merge($terms, $this->tokenize((string) $topic));
            }
        }

        $scored = [];
        foreach ($this->chunks as $chunk) {
            $score = 0.0;
            foreach ($terms as $term) {
                if (in_array($term, $chunk['tokens'], true)) {
                    $score += 2.0;
                } elseif (Str::contains($chunk['text'], $term)) {
                    $score += 0.5;
                }
            }
            if ($score > 0) {
                $scored[] = [
                    'source' => $chunk['source'],
                    'excerpt' => Str::limit(trim($chunk['text']), 900),
                    'score' => $score,
                ];
            }
        }

        usort($scored, fn ($a, $b) => $b['score'] <=> $a['score']);

        return array_slice($scored, 0, $limit);
    }

    protected function loadChunks(): void
    {
        if ($this->chunks !== null) {
            return;
        }

        $this->chunks = [];
        $paths = [
            resource_path('copilot/knowledge'),
            base_path('DEPLOYMENT.md'),
        ];

        foreach ($paths as $path) {
            if (is_file($path)) {
                $this->ingestFile($path);
            } elseif (is_dir($path)) {
                foreach (glob($path.'/*.md') ?: [] as $file) {
                    $this->ingestFile($file);
                }
            }
        }
    }

    protected function ingestFile(string $path): void
    {
        $raw = file_get_contents($path);
        if ($raw === false) {
            return;
        }

        $source = str_replace(base_path().DIRECTORY_SEPARATOR, '', $path);
        $sections = preg_split("/\n(?=#{1,3} )/", $raw) ?: [$raw];

        foreach ($sections as $section) {
            $section = trim($section);
            if ($section === '') {
                continue;
            }
            $this->chunks[] = [
                'source' => $source,
                'text' => $section,
                'tokens' => $this->tokenize($section),
            ];
        }
    }

    /**
     * @return list<string>
     */
    protected function tokenize(string $text): array
    {
        $text = strtolower($text);
        $text = preg_replace('/[^a-z0-9\s]/', ' ', $text) ?? $text;
        $parts = preg_split('/\s+/', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return array_values(array_unique(array_filter($parts, fn ($p) => strlen($p) > 2)));
    }
}