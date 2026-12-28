<?php
declare(strict_types=1);

namespace CareOfID\Http\Controllers;

use CareOfID\Domain\Identity\PublicSearchRepository;
use CareOfID\Domain\Provider\ProviderProfileUrlParser;
use CareOfID\Domain\Provider\ProviderRepository;
use CareOfID\Http\Request;
use CareOfID\Http\Response;
use CareOfID\Infrastructure\Analytics\SearchRecorder;
use CareOfID\Support\Clock;

final class ApiSearchController
{
    public function __construct(private PublicSearchRepository $search, private ProviderProfileUrlParser $urls, private ProviderRepository $providers, private SearchRecorder $analytics, private Clock $clock) {}

    public function __invoke(Request $request): Response
    {
        $raw = $request->query['q'] ?? '';
        if (!is_string($raw) || !mb_check_encoding($raw, 'UTF-8')) return Response::apiError('invalid_query', 'Provide a valid search query.', 422);
        $q = trim((string) preg_replace('/\s+/u', ' ', $raw));
        if (mb_strlen($q) < 2 || mb_strlen($q) > 100) return Response::apiError('invalid_query', 'Search text must be between 2 and 100 characters.', 422);
        $page = filter_var($request->query['page'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 100]]);
        if ($page === false) return Response::apiError('invalid_page', 'Page must be an integer between 1 and 100.', 422);
        $scope = $request->query['scope'] ?? 'all';
        $sort = $request->query['sort'] ?? 'relevance';
        $provider = $request->query['provider'] ?? '';
        if (!is_string($scope) || !in_array($scope, ['all', 'coid', 'name', 'phone'], true)) return Response::apiError('invalid_scope', 'Invalid search scope.', 422);
        if (!is_string($sort) || !in_array($sort, ['relevance', 'coid', 'name'], true)) return Response::apiError('invalid_sort', 'Invalid sort order.', 422);
        if (!is_string($provider) || ($provider !== '' && !in_array($provider, array_column($this->providers->active(), 'slug'), true))) return Response::apiError('invalid_provider', 'Invalid provider.', 422);
        $phone = preg_match('/^\+[1-9][0-9]{7,14}$/', $q) ? $q : null;
        $data = $this->search->search($q, $page, 10, $this->urls->parse($q), $scope, $provider, $sort, $phone);
        $this->analytics->record($request->clientIp, $request->userAgent, $this->clock->now());
        $results = array_map(static fn (array $row): array => [
            'coid' => $row['coid'],
            'name' => trim($row['first_name'] . ' ' . $row['last_name']),
            'profilePath' => '/' . rawurlencode($row['coid']),
        ], $data['results']);
        return Response::apiSuccess(['results' => $results, 'page' => $data['page'], 'hasMore' => $page < 100 && $data['has_more']]);
    }
}
