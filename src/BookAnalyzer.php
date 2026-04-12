<?php

namespace BookInventory;

use Symfony\AI\Agent\Agent;
use Symfony\AI\Platform\Bridge\OpenAi\GPT;
use Symfony\AI\Platform\Bridge\OpenAi\PlatformFactory;
use Symfony\AI\Platform\Message\Content\ImageUrl;
use Symfony\AI\Platform\Message\Message;
use Symfony\AI\Platform\Message\MessageBag;

class BookAnalyzer
{
    private Agent $agent;

    public function __construct(string $apiKey)
    {
        $platform = PlatformFactory::create($apiKey);
        $model = new GPT(GPT::GPT_4O);
        $this->agent = new Agent($platform, $model);
    }

    /**
     * Analyze a photo URL and return extracted book data, or null if no book is identified.
     *
     * @return array{title: string, authors: string, isbn: string, classification: string, age_range: string}|null
     */
    public function analyze(string $imageUrl): ?array
    {
        $messages = new MessageBag(
            Message::forSystem(
                'You are a book image analyzer bot that helps identify books shown in photos. ' .
                'Return only valid JSON with no markdown formatting.'
            ),
            Message::ofUser(
                'Extract book title, author and ISBN from this image. ' .
                'If multiple books are detected, use the one shown most prominently. ' .
                'Return metadata as JSON: {"title": "...", "authors": "...", "isbn": "...", "classification": "...", "age_range": "..."}. ' .
                'If no book is clearly identifiable, return {"error": "no_book_found"}.',
                new ImageUrl($imageUrl),
            ),
        );

        $result = $this->callWithRetry(fn() => $this->agent->call($messages));
        $content = $this->extractContent($result);
        $data = json_decode($this->stripMarkdownJson($content), true);

        if (!is_array($data) || isset($data['error'])) {
            return null;
        }

        return $data;
    }

    private function callWithRetry(callable $call, int $maxRetries = 5): mixed
    {
        $delay = 5;

        for ($attempt = 0; $attempt <= $maxRetries; $attempt++) {
            try {
                return $call();
            } catch (\Throwable $e) {
                $isRateLimit = str_contains($e->getMessage(), '429')
                    || str_contains(strtolower($e->getMessage()), 'rate limit')
                    || str_contains(strtolower($e->getMessage()), 'too many requests');

                if (!$isRateLimit || $attempt === $maxRetries) {
                    throw $e;
                }

                echo "OpenAI rate limit hit. Waiting {$delay}s...\n";
                sleep($delay);
                $delay = min($delay * 2, 120);
            }
        }

        throw new \RuntimeException('Max retries exceeded');
    }

    private function extractContent(mixed $result): string
    {
        if (method_exists($result, 'getContent')) {
            return (string) $result->getContent();
        }

        return (string) $result;
    }

    private function stripMarkdownJson(string $content): string
    {
        if (preg_match('/```(?:json)?\s*([\s\S]*?)```/i', $content, $matches)) {
            return trim($matches[1]);
        }

        return trim($content);
    }
}
