<?php

namespace BookInventory;

use Google\Client;
use GuzzleHttp\Exception\ClientException;
use InvalidArgumentException;
use RuntimeException;

class GooglePhotosClient
{
    private Client $client;

    public function __construct(
        string $clientId,
        string $clientSecret,
        private readonly string $tokenFile,
    ) {
        $this->client = new Client();
        $this->client->setClientId($clientId);
        $this->client->setClientSecret($clientSecret);
        $this->client->setRedirectUri('urn:ietf:wg:oauth:2.0:oob');
        $this->client->addScope('https://www.googleapis.com/auth/photoslibrary.readonly');
        $this->client->setAccessType('offline');
        $this->client->setPrompt('consent');
    }

    public function authenticate(): void
    {
        if (file_exists($this->tokenFile)) {
            $token = json_decode(file_get_contents($this->tokenFile), true);
            $this->client->setAccessToken($token);

            if ($this->client->isAccessTokenExpired()) {
                if ($this->client->getRefreshToken()) {
                    $this->client->fetchAccessTokenWithRefreshToken($this->client->getRefreshToken());
                    file_put_contents($this->tokenFile, json_encode($this->client->getAccessToken()));
                    echo "Token refreshed.\n";
                } else {
                    $this->runOAuthFlow();
                }
            }
        } else {
            $this->runOAuthFlow();
        }
    }

    private function runOAuthFlow(): void
    {
        $authUrl = $this->client->createAuthUrl();
        echo "\nAuthorization required. Open the following URL in your browser:\n\n";
        echo $authUrl . "\n\n";
        echo "After granting access, paste the authorization code here: ";
        $code = trim(fgets(STDIN));

        $token = $this->client->fetchAccessTokenWithAuthCode($code);
        if (isset($token['error'])) {
            throw new RuntimeException('OAuth error: ' . ($token['error_description'] ?? $token['error']));
        }

        $this->client->setAccessToken($token);
        file_put_contents($this->tokenFile, json_encode($token));
        echo "Token saved to {$this->tokenFile}\n";
    }

    public function extractAlbumId(string $input): string
    {
        if (preg_match('~/album/([a-zA-Z0-9_-]+)~', $input, $matches)) {
            return $matches[1];
        }

        if (preg_match('/^[a-zA-Z0-9_-]+$/', $input)) {
            return $input;
        }

        throw new InvalidArgumentException("Cannot extract album ID from: $input");
    }

    public function countAlbumPhotos(string $albumId): int
    {
        $http = $this->client->authorize();
        $response = $this->requestWithRetry(
            fn() => $http->get("https://photoslibrary.googleapis.com/v1/albums/{$albumId}")
        );
        $data = json_decode((string) $response->getBody(), true);

        return (int) ($data['mediaItemsCount'] ?? 0);
    }

    /**
     * @return \Generator<array{id: string, baseUrl: string, filename: string}>
     */
    public function getMediaItemsFromAlbum(string $albumId): \Generator
    {
        $http = $this->client->authorize();
        $pageToken = null;

        do {
            $body = ['albumId' => $albumId, 'pageSize' => 100];
            if ($pageToken !== null) {
                $body['pageToken'] = $pageToken;
            }

            $response = $this->requestWithRetry(
                fn() => $http->post(
                    'https://photoslibrary.googleapis.com/v1/mediaItems:search',
                    ['json' => $body]
                )
            );

            $data = json_decode((string) $response->getBody(), true);

            foreach ($data['mediaItems'] ?? [] as $item) {
                // Skip videos; only yield photos
                if (isset($item['mediaMetadata']['photo'])) {
                    yield $item;
                }
            }

            $pageToken = $data['nextPageToken'] ?? null;
        } while ($pageToken !== null);
    }

    private function requestWithRetry(callable $request, int $maxRetries = 5): mixed
    {
        $delay = 2;

        for ($attempt = 0; $attempt <= $maxRetries; $attempt++) {
            try {
                return $request();
            } catch (ClientException $e) {
                if ($e->getResponse()->getStatusCode() !== 429 || $attempt === $maxRetries) {
                    throw $e;
                }

                $retryAfter = (int) ($e->getResponse()->getHeaderLine('Retry-After') ?: $delay);
                echo "Google rate limit hit. Waiting {$retryAfter}s...\n";
                sleep($retryAfter);
                $delay = min($delay * 2, 60);
            }
        }

        throw new RuntimeException('Max retries exceeded');
    }
}
