<?php

namespace BookInventory;

use Google\Client;
use RuntimeException;

class GooglePhotosClient
{
    private Client $client;

    public function __construct(
        private readonly string $clientId,
        private readonly string $clientSecret,
        private readonly string $tokenFile,
    ) {
        $this->client = new Client();
        $this->client->setClientId($clientId);
        $this->client->setClientSecret($clientSecret);
        $this->client->setRedirectUri('urn:ietf:wg:oauth:2.0:oob');
        $this->client->addScope('https://www.googleapis.com/auth/photospicker.mediaitems.readonly');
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
                    $token = $this->client->fetchAccessTokenWithRefreshToken($this->client->getRefreshToken());

                    if (($token['error_description'] ?? '') === 'Token has been expired or revoked.') {
                        $this->runOAuthFlow();
                    } else {
                        file_put_contents($this->tokenFile, json_encode($this->client->getAccessToken()));
                    }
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

    public function createSession(): array
    {
        $response = $this->request('POST', '/v1/sessions', ['body' => '']);

        return [
            'id'           => $response['id'],
            'pickerUri'    => $response['pickerUri'],
            'pollInterval' => $this->parseDurationSeconds($response['pollingConfig']['pollInterval'] ?? '4s'),
        ];
    }

    public function isSelectionDone(string $sessionId): bool
    {
        $response = $this->request('GET', "/v1/sessions/{$sessionId}");

        return (bool) ($response['mediaItemsSet'] ?? false);
    }

    /**
     * @return \Generator<array{id: string, filename: string, mimeType: string, baseUrl: string}>
     */
    public function getSelectedMediaItems(string $sessionId): \Generator
    {
        $pageToken = null;

        do {
            $query = ['sessionId' => $sessionId, 'pageSize' => 100];
            if ($pageToken !== null) {
                $query['pageToken'] = $pageToken;
            }

            $response = $this->request('GET', '/v1/mediaItems?' . http_build_query($query));

            foreach ($response['mediaItems'] ?? [] as $item) {
                if (($item['type'] ?? '') !== 'PHOTO') {
                    continue;
                }
                yield [
                    'id'       => $item['id'],
                    'filename' => $item['mediaFile']['filename'] ?? $item['id'],
                    'mimeType' => $item['mediaFile']['mimeType'] ?? 'image/jpeg',
                    'baseUrl'  => $item['mediaFile']['baseUrl'],
                ];
            }

            $pageToken = $response['nextPageToken'] ?? null;
        } while ($pageToken !== null);
    }

    public function downloadImage(string $baseUrl): string
    {
        // Append size parameter; Picker API requires at least one parameter on the baseUrl
        $http = $this->client->authorize();
        $response = $http->get($baseUrl . '=w2048');

        if ($response->getStatusCode() !== 200) {
            throw new RuntimeException('Failed to download image: HTTP ' . $response->getStatusCode());
        }

        return (string) $response->getBody();
    }

    public function deleteSession(string $sessionId): void
    {
        $this->request('DELETE', "/v1/sessions/{$sessionId}");
    }

    private function request(string $method, string $path, array $options = []): array
    {
        $http = $this->client->authorize();
        $delay = 2;

        for ($attempt = 0; $attempt <= 5; $attempt++) {
            $response = $http->request($method, 'https://photospicker.googleapis.com' . $path, $options);
            $status = $response->getStatusCode();

            if ($status === 200 || $status === 204) {
                $body = (string) $response->getBody();
                return $body !== '' ? json_decode($body, true) : [];
            }

            $body = json_decode((string) $response->getBody(), true);
            $message = $body['error']['message'] ?? "HTTP $status";

            if ($status === 429) {
                if ($attempt === 5) {
                    throw new RuntimeException('Rate limit exceeded after retries');
                }
                $retryAfter = (int) ($response->getHeaderLine('Retry-After') ?: $delay);
                echo "Rate limit hit. Waiting {$retryAfter}s...\n";
                sleep($retryAfter);
                $delay = min($delay * 2, 60);
                continue;
            }

            throw new RuntimeException("Picker API error $status: $message");
        }

        throw new RuntimeException('Max retries exceeded');
    }

    private function parseDurationSeconds(string $duration): int
    {
        // Duration format: "4s" or "1.5s"
        return (int) rtrim($duration, 's');
    }
}
