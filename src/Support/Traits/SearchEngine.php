<?php

namespace App\Support\Traits;

use App\Actions\Providers\SerializeEpisodeAction;
use App\Support\Media;
use GuzzleHttp\Client;

trait SearchEngine
{
    use HandleRequest;

    public function getAllSearchPromises(int $episodeNumber, int $season, string $slug): array
    {
        if ($this->mustSerializeEpisode()) {
            $episodeNumber = SerializeEpisodeAction::run($episodeNumber);
        }

        $endpoints = [
            $this->getSearchEpisodeEndpoint($episodeNumber, $season, $slug),
        ];

        if (!$this->canUsePrefix() && !$this->canUseSuffix()) {
            return $endpoints;
        }

        if ($this->canUsePrefix() && $this->mustUsePrefixes()) {
            foreach (Media::COMMON_PREFIXES as $prefix) {
                $endpoints[] = $this->getSearchEpisodeEndpoint($episodeNumber, $season, "$prefix-$slug");
            }
        }

        if ($this->canUseSuffix() && $this->mustUseSuffixes()) {
            foreach (Media::COMMON_SUFFIXES as $suffix) {
                $endpoints[] = $this->getSearchEpisodeEndpoint($episodeNumber, $season, "$slug-$suffix");
            }
        }

        return $endpoints;
    }

    /**
     * @throws \Throwable
     */
    public function search(int $episodeNumber, int $season, string $slug): array
    {
        $response = [];
        $endpoints = $this->getAllSearchPromises($episodeNumber, $season, $slug);

        foreach ($endpoints as $endpoint) {
            try {
                $client = new Client([
                    'base_uri' => $this->baseUrl(),
                    'timeout' => 25,
                    'connect_timeout' => 10,
                    'allow_redirects' => true,
                    'headers' => [
                        'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36',
                        'Accept' => 'text/html,application/xhtml+xml,application/xml;q=0.9,image/avif,image/webp,*/*;q=0.8',
                        'Accept-Language' => 'pt-BR,pt;q=0.9,en-US;q=0.8,en;q=0.7',
                        'Referer' => 'https://animesonlinecc.to/',
                    ],
                ]);

                $promiseResponse = $client->request($this->searchRequestMethod(), $endpoint);

                $response[] = match (true) {
                    $this->responseHasError($promiseResponse) && !$this->ignoreOnFail() => [
                        'error' => true,
                        'searched_endpoint' => $endpoint,
                        'episode' => null,
                    ],
                    $this->mustHandleResponse() => [
                        'error' => false,
                        'searched_endpoint' => $endpoint,
                        'episode' => $this->handleResponse($promiseResponse),
                    ],
                    default => [
                        'error' => false,
                        'searched_endpoint' => $endpoint,
                        'episode' => $endpoint,
                    ],
                };
            } catch (\Throwable $exception) {
                error_log(sprintf(
                    '[SugoiAPI] Provider request failed. Endpoint: %s | Exception: %s | Message: %s',
                    $endpoint,
                    get_class($exception),
                    $exception->getMessage()
                ));

                if (!$this->ignoreOnFail()) {
                    $response[] = [
                        'error' => true,
                        'searched_endpoint' => $endpoint,
                        'episode' => null,
                    ];
                }
            }
        }

        return $response;
    }
}
