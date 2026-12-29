<?php

declare(strict_types=1);

namespace PoliPage\Tests\Contract;

use PHPUnit\Framework\AssertionFailedError;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\SkippedTest;
use PHPUnit\Framework\TestCase;
use PoliPage\Exception\ConnectionException;
use PoliPage\Exception\InvalidResponseException;
use PoliPage\Exception\TimeoutException;
use PoliPage\Internal\Constants;
use PoliPage\PoliPageException;

/**
 * Conformance with the Poli Page API contract
 * (https://github.com/poli-page/api-contract).
 *
 * CI copies the pinned `contract.json` with the `poli-page/api-contract`
 * action and sets `POLI_CONTRACT` to its path. Every `kind: "sdk"` case runs
 * against a local HTTP server (its own process) that answers the case's
 * `responses` in order and records each request; the test then compares the
 * recorded requests, the `onRequest` / `onRetry` events and the normalized
 * result with the case's `expect`. Timing is checked as lower bounds: the
 * gap before a request on the server's clock, the duration of the whole call
 * (`expect.minCallMs`) on the test's `hrtime()` clock. Each case runs
 * through Guzzle and through Symfony HttpClient.
 *
 * Every case this SDK runs must pass with each client: `testEveryCasePassed`
 * compares the ids that passed with the contract's. A case that requires
 * cancellation is left out unless `policy.cancellationSdks` lists this SDK.
 *
 * `testCensus` runs the contract's {@see Census}: the SDK has every method,
 * param and error code of the contract, and no other.
 *
 * Locally: `POLI_CONTRACT=/path/to/contract.json composer test`. Without it
 * the contract tests fail.
 */
#[CoversNothing]
final class ContractTest extends TestCase
{
    /** The normalization ids this test applies; each must be listed in the contract's policy. */
    private const NORMALIZATIONS_USED = [
        'N-STATUS-NULL', 'N-REQID-NULL', 'N-BYTES', 'N-DELETE-NULL', 'N-THUMBS-ARRAY',
        'N-PREVIEW', 'N-IDENTITY', 'N-DESCRIPTOR', 'N-DURATION-MS', 'N-PROOF', 'N-VERIFY',
    ];

    /** @var array<string, list<string>> HTTP client to the ids of the cases that passed with it. */
    private static array $passed = [];

    private const UUID_V4 = '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/';

    /**
     * One row per case, named by its id. When the contract cannot be read,
     * one row whose test reports why.
     *
     * @return iterable<string, array{string}>
     */
    public static function sdkCaseIds(): iterable
    {
        $path = getenv('POLI_CONTRACT');
        try {
            $ids = is_string($path) && $path !== '' ? array_keys(ContractFile::load($path)->sdkCases()) : [];
        } catch (ContractException) {
            $ids = [];
        }
        if ($ids === []) {
            yield 'contract' => [''];
        }
        foreach ($ids as $id) {
            yield $id => [$id];
        }
    }

    public function testContractHasSdkCasesAndKnownKinds(): void
    {
        $contract = $this->contract();
        self::assertNotSame([], $contract->sdkCases(), 'the contract has no kind "sdk" case');
        $unknown = array_values(array_filter($contract->kinds, static fn (string $kind): bool => !in_array($kind, ['sdk', 'impl'], true)));
        self::assertSame([], $unknown, 'case kinds other than "sdk" and "impl"');
    }

    public function testAppliesOnlyTheNormalizationsTheContractAllows(): void
    {
        $allowed = $this->contract()->stringList('normalizations');
        self::assertSame([], array_values(array_diff(self::NORMALIZATIONS_USED, $allowed)));
    }

    public function testAMissingContractFails(): void
    {
        $path = getenv('POLI_CONTRACT');
        putenv('POLI_CONTRACT');
        try {
            $this->contract();
            $thrown = null;
        } catch (\Throwable $e) {
            $thrown = $e;
        } finally {
            if ($path !== false) {
                putenv('POLI_CONTRACT=' . $path);
            }
        }
        self::assertInstanceOf(AssertionFailedError::class, $thrown);
        self::assertNotInstanceOf(SkippedTest::class, $thrown);
        self::assertStringContainsString('POLI_CONTRACT is not set', $thrown->getMessage());
    }

    /**
     * @return iterable<string, array{array<string, list<string>>, string}>
     */
    public static function incompleteRuns(): iterable
    {
        yield 'a case that did not pass' => [['guzzle' => ['a', 'b'], 'symfony' => ['a']], 'passed case ids with symfony'];
        yield 'a client that ran nothing' => [['symfony' => ['a', 'b']], 'passed case ids with guzzle'];
    }

    /**
     * @param array<string, list<string>> $passed
     */
    #[DataProvider('incompleteRuns')]
    public function testAnIncompleteRunFailsThePassedIdCheck(array $passed, string $message): void
    {
        $this->expectException(AssertionFailedError::class);
        $this->expectExceptionMessage($message);

        self::assertEveryCasePassed(['a', 'b'], $passed);
    }

    public function testAMinCallMsBoundIsNeverSkippedInSilence(): void
    {
        $stopped = self::syntheticCase(['minCallMs' => 150], stopAfterRetryEvents: 1);

        try {
            self::assertCallDuration($stopped, null);
            self::fail('a call stopped at a retry event skipped its minCallMs bound');
        } catch (ContractException $e) {
            self::assertStringContainsString('synthetic.case: expect.minCallMs is set but the call was stopped', $e->getMessage());
        }
        self::assertCallDuration($stopped, 150);
        self::assertCallDuration(self::syntheticCase([]), null);
    }

    public function testACallShorterThanMinCallMsFails(): void
    {
        $this->expectException(AssertionFailedError::class);
        $this->expectExceptionMessage('call duration');

        self::assertCallDuration(self::syntheticCase(['minCallMs' => 150]), 149);
    }

    /**
     * @return iterable<string, array{array<string, array{string, string}>, list<string>}>
     */
    public static function censusRuns(): iterable
    {
        yield 'this SDK' => [[], []];
        yield 'a fake public method' => [
            ['src/Render.php' => [
                'private static function requireProject(',
                'public function fakeMethod(): void {} private static function requireProject(',
            ]],
            ['Render: extra method render.fakeMethod'],
        ];
    }

    /**
     * @param array<string, array{string, string}> $edits
     * @param list<string>                         $problems
     */
    #[DataProvider('censusRuns')]
    public function testCensus(array $edits, array $problems): void
    {
        $this->contract();
        $result = Census::run((string) getenv('POLI_CONTRACT'), $edits);

        self::assertSame($problems, $result['problems'], $result['errors']);
        self::assertSame($problems === [] ? 0 : 1, $result['status'], $result['errors']);
    }

    public function testSdkMessagesMatchThePolicy(): void
    {
        $contract = $this->contract();
        $errors = $contract->sdkErrors();
        $messages = [
            'invalid_options' => Constants::MESSAGE_INVALID_OPTIONS,
            'network_error' => Constants::MESSAGE_NETWORK_ERROR,
            'timeout' => Constants::MESSAGE_TIMEOUT,
            'DOWNLOAD_FAILED' => Constants::MESSAGE_DOWNLOAD_FAILED,
            'invalid_response' => Constants::MESSAGE_INVALID_RESPONSE,
            // The SDK has a render-to-file helper, renderToFile().
            'io_error' => Constants::MESSAGE_IO_ERROR,
            'PROJECT_REQUIRED_FOR_DOCUMENT' => Constants::MESSAGE_PROJECT_REQUIRED,
        ];
        $policy = [];
        foreach (array_keys($messages) as $code) {
            $policy[$code] = $errors[$code]['message'] ?? null;
        }
        self::assertSame($policy, $messages);
        // verifyFile() reads a file: its io_error has a message of its own.
        self::assertSame($errors['io_error']['readMessage'] ?? null, Constants::MESSAGE_IO_READ_ERROR);
        self::assertSame($contract->downloadNetworkMessage(), Constants::MESSAGE_DOWNLOAD_FAILED_NETWORK);
        self::assertSame($contract->downloadTimeoutMessage(), Constants::MESSAGE_DOWNLOAD_FAILED_TIMEOUT);

        $sdkCodes = array_keys($errors);
        if (!$contract->runsCancellation()) {
            $sdkCodes = array_diff($sdkCodes, ['aborted']);
        }
        sort($sdkCodes);
        $raised = array_keys($messages);
        sort($raised);
        self::assertSame($sdkCodes, $raised, 'the SDK codes of the policy this SDK raises');
    }

    public function testToPayloadStatusMatchesThePolicy(): void
    {
        $errors = [
            'network_error' => new ConnectionException('m', PoliPageException::NETWORK_ERROR),
            'timeout' => new TimeoutException('m', PoliPageException::TIMEOUT),
            'invalid_response' => new InvalidResponseException('m', PoliPageException::INVALID_RESPONSE, 200),
        ];
        $statuses = [];
        foreach ($errors as $code => $error) {
            $statuses[$code] = $error->toPayload()['status'];
        }
        $policy = $this->contract()->implStatusForSdkCode();
        ksort($policy);
        ksort($statuses);
        self::assertSame($policy, $statuses);
        self::assertSame($this->contract()->stringList('implErrorBody'), array_keys($errors['timeout']->toPayload()));
    }

    public function testRetryPolicyMatches(): void
    {
        $contract = $this->contract();
        $codes = $contract->stringList('nonRetryableCodes');
        sort($codes);
        $sdk = Constants::NON_RETRYABLE_CODES;
        sort($sdk);
        self::assertSame($codes, $sdk);
        self::assertSame($contract->policy['retryAfterClampMs'] ?? null, (int) (Constants::RETRY_AFTER_CAP_SECONDS * 1000));
    }

    public function testClientDefaultsMatchThePolicy(): void
    {
        self::assertSame(self::canonical($this->contract()->policy['defaults'] ?? null), self::canonical([
            'baseUrl' => Constants::DEFAULT_BASE_URL,
            'maxRetries' => Constants::DEFAULT_MAX_RETRIES,
            'retryDelayMs' => (int) (Constants::DEFAULT_RETRY_DELAY_SECONDS * 1000),
            'timeoutMs' => (int) (Constants::DEFAULT_TIMEOUT_SECONDS * 1000),
        ]));
    }

    public function testACaseWithoutOptionsGivesTheClientNone(): void
    {
        $case = self::syntheticCase([], options: null);

        self::assertSame([null, null, null], [$case->maxRetries, $case->retryDelayMs, $case->timeoutMs]);
    }

    /**
     * @return iterable<string, array{array<string, string>, array<string, string>, array<string, string>}>
     *         the headers sent, the expected ones and what the comparison sees
     */
    public static function headerExpectations(): iterable
    {
        $agent = '^poli-page-sdk-(node|php)/[0-9.]+$';
        yield 'a matching value, the name in any case' => [
            ['accept' => 'application/json', 'x-other' => 'ignored'],
            ['Accept' => '^application/json$'],
            ['Accept' => '^application/json$'],
        ];
        yield 'a value that does not match' => [
            ['accept' => 'text/html'], ['Accept' => '^application/json$'], ['Accept' => 'text/html'],
        ];
        yield 'a header not sent' => [[], ['Accept' => '^application/json$'], ['Accept' => 'absent']];
        yield 'this SDK\'s User-Agent' => [
            ['user-agent' => 'poli-page-sdk-php/1.2.3'], ['User-Agent' => $agent], ['User-Agent' => $agent],
        ];
        yield 'another SDK\'s User-Agent' => [
            ['user-agent' => 'poli-page-sdk-node/1.2.3'],
            ['User-Agent' => $agent],
            ['User-Agent' => 'poli-page-sdk-node/1.2.3'],
        ];
    }

    /**
     * @param array<string, string> $sent
     * @param array<string, string> $expected
     * @param array<string, string> $seen
     */
    #[DataProvider('headerExpectations')]
    public function testExpectedHeadersAreRegularExpressions(array $sent, array $expected, array $seen): void
    {
        self::assertSame($seen, (array) self::describeHeaders($sent, (object) $expected));
    }

    #[DataProvider('sdkCaseIds')]
    public function testCaseWithGuzzle(string $id): void
    {
        $this->runListedCase($id, 'guzzle');
    }

    #[DataProvider('sdkCaseIds')]
    public function testCaseWithSymfonyHttpClient(string $id): void
    {
        $this->runListedCase($id, 'symfony');
    }

    /**
     * Declared after the case tests, which PHPUnit runs first: each case this
     * SDK runs passed with each client. A case that was skipped or never
     * yielded fails here.
     */
    public function testEveryCasePassed(): void
    {
        self::assertEveryCasePassed($this->contract()->runningIds(), self::$passed);
    }

    private function contract(): ContractFile
    {
        $path = getenv('POLI_CONTRACT');
        if (!is_string($path) || $path === '') {
            self::fail('POLI_CONTRACT is not set: set it to the path of the contract.json '
                . 'that api-contract.pin names');
        }

        return ContractFile::load($path);
    }

    private function runListedCase(string $id, string $httpClient): void
    {
        $contract = $this->contract();
        $case = $contract->sdkCase($id);
        if (!$contract->runs($case)) {
            self::markTestSkipped(sprintf('policy.cancellationSdks does not list %s', ContractFile::SDK_NAME));
        }
        $this->runCase($case, $httpClient);
        self::$passed[$httpClient][] = $id;
    }

    /**
     * @param list<string>                $ids    the cases this SDK runs
     * @param array<string, list<string>> $passed HTTP client to the ids that passed with it
     */
    private static function assertEveryCasePassed(array $ids, array $passed): void
    {
        sort($ids);
        foreach (CaseInvoker::HTTP_CLIENTS as $httpClient) {
            $got = $passed[$httpClient] ?? [];
            sort($got);
            self::assertSame($ids, $got, 'passed case ids with ' . $httpClient);
        }
    }

    private function runCase(ContractCase $case, string $httpClient): void
    {
        if ($case->cancelAfterMs !== null) {
            throw new ContractException('The PHP SDK has no cancellation: cancelAfterMs cannot run');
        }
        $case->checkPlaceholders();

        $server = new MockServer($case->responses());
        try {
            $invoker = new CaseInvoker($case, $server->origin);
            $result = $invoker->run($httpClient);
        } finally {
            $recording = $server->stop();
        }
        if ($recording['problems'] !== []) {
            throw new ContractException('mock server: ' . implode('; ', $recording['problems']));
        }

        [$events, $requests, $checkResult] = $case->expectedPrefix();
        $mock = $server->origin;
        self::assertSame(
            self::canonical(Placeholders::substitute($requests, $mock)),
            self::canonical($this->describeRequests($recording['requests'], $requests, $invoker->apiKey())),
            'requests',
        );
        self::assertSame(
            self::canonical($events),
            self::canonical($this->describeEvents($invoker->events, $events)),
            'onRequest / onRetry events',
        );
        self::assertCallDuration($case, $invoker->callMs);
        if ($checkResult) {
            self::assertSame(
                self::canonical(Placeholders::substitute($case->expectedResult(), $mock)),
                self::canonical($result),
                'result',
            );
        }
    }

    /**
     * A `kind: "sdk"` case with this `expect`, for the checks that need no
     * contract file.
     *
     * @param array<string, mixed>    $expect
     * @param array<string, int>|null $options
     */
    private static function syntheticCase(
        array $expect,
        ?int $stopAfterRetryEvents = null,
        ?array $options = ['maxRetries' => 1, 'retryDelayMs' => 10, 'timeoutMs' => 1000],
    ): ContractCase {
        $case = [
            'id' => 'synthetic.case',
            'kind' => 'sdk',
            'call' => ['method' => 'documents.get', 'args' => ['doc_1']],
            'responses' => [],
            'expect' => $expect,
        ];
        if ($options !== null) {
            $case['options'] = $options;
        }
        if ($stopAfterRetryEvents !== null) {
            $case['stopAfterRetryEvents'] = $stopAfterRetryEvents;
        }
        $object = json_decode(json_encode($case, JSON_THROW_ON_ERROR), false, 512, JSON_THROW_ON_ERROR);
        self::assertInstanceOf(\stdClass::class, $object);

        return new ContractCase($case, $object);
    }

    /**
     * `expect.minCallMs`, when the case sets it: the call lasted at least that
     * long. A bound is never skipped in silence: a call stopped at a retry
     * event has no duration to check (`$callMs` null), which is a
     * ContractException.
     */
    private static function assertCallDuration(ContractCase $case, ?int $callMs): void
    {
        if ($case->minCallMs === null) {
            return;
        }
        if ($callMs === null) {
            throw new ContractException(sprintf(
                '%s: expect.minCallMs is set but the call was stopped at a retry event, so its duration cannot be checked',
                $case->id,
            ));
        }
        // N-DURATION-MS: compared in whole milliseconds, like a gap.
        self::assertSame(
            ['minCallMs' => $case->minCallMs],
            ['minCallMs' => $callMs >= $case->minCallMs ? $case->minCallMs : sprintf('only %d ms', $callMs)],
            'call duration',
        );
    }

    /**
     * The recorded requests in the shape of `expect.requests`. A field that
     * breaks the expectation keeps the observed value, so the diff shows it.
     *
     * @param list<RecordedRequest>      $recorded
     * @param list<array<string, mixed>> $expected
     *
     * @return list<array<string, mixed>>
     */
    private function describeRequests(array $recorded, array $expected, string $apiKey): array
    {
        $firstKey = null;
        $out = [];
        foreach ($recorded as $i => $request) {
            $want = $expected[$i] ?? [];
            $authorization = $request->headers['authorization'] ?? null;
            $auth = match ($authorization) {
                null => 'none',
                'Bearer ' . $apiKey => 'bearer',
                default => 'unexpected Authorization: ' . $authorization,
            };
            $key = $request->headers['idempotency-key'] ?? null;
            if ($key === null) {
                $idempotencyKey = 'absent';
            } elseif (preg_match(self::UUID_V4, $key) !== 1) {
                $idempotencyKey = 'not a lowercase UUID v4: ' . $key;
            } else {
                $firstKey ??= $key;
                $idempotencyKey = $key === $firstKey ? 'stable' : sprintf('changed: %s then %s', $firstKey, $key);
            }
            $item = [
                'method' => $request->method,
                'path' => $request->target,
                'auth' => $auth,
                'idempotencyKey' => $idempotencyKey,
            ];
            if (array_key_exists('json', $want)) {
                try {
                    $item['json'] = json_decode($request->body, false, 512, JSON_THROW_ON_ERROR);
                } catch (\JsonException) {
                    $item['json'] = 'body is not JSON: ' . $request->body;
                }
            }
            if (array_key_exists('headers', $want)) {
                $expectedHeaders = $want['headers'];
                if (!$expectedHeaders instanceof \stdClass) {
                    throw new ContractException('contract.json: the headers of an expected request are not an object');
                }
                $item['headers'] = self::describeHeaders($request->headers, $expectedHeaders);
            }
            if (array_key_exists('minGapMsBefore', $want)) {
                // N-DURATION-MS: the measured gap is compared in integer
                // milliseconds, so a timer waking a fraction of a millisecond
                // early is not a short wait.
                $gapMs = $i > 0 ? (int) round(($request->atNs - $recorded[$i - 1]->atNs) / 1_000_000) : 0;
                $minGap = $want['minGapMsBefore'];
                $item['minGapMsBefore'] = is_int($minGap) && $gapMs >= $minGap ? $minGap : sprintf('only %d ms', $gapMs);
            }
            $out[] = $item;
        }

        return $out;
    }

    /**
     * The expected headers: each keeps its regular expression when a header
     * of that name, in any case, matches it, else shows the value sent, or
     * `absent`. The expression of `User-Agent` accepts any SDK's name, so
     * that one must also be this SDK's.
     *
     * @param array<string, string> $sent lowercased names
     */
    private static function describeHeaders(array $sent, \stdClass $expected): \stdClass
    {
        $seen = new \stdClass();
        foreach (Json::fields($expected) as $name => $pattern) {
            if (!is_string($pattern)) {
                throw new ContractException('contract.json: an expected header is not a regular expression');
            }
            $value = $sent[strtolower($name)] ?? null;
            $matches = $value !== null
                && preg_match('~' . str_replace('~', '\~', $pattern) . '~', $value) === 1
                && (strtolower($name) !== 'user-agent' || str_starts_with($value, Constants::USER_AGENT_PREFIX));
            $seen->{$name} = $matches ? $pattern : $value ?? 'absent';
        }

        return $seen;
    }

    /**
     * The observed events, with a delay inside an expected range shown as that range.
     *
     * @param list<array<string, int|string>> $actual
     * @param list<array<array-key, mixed>>   $expected
     *
     * @return list<array<array-key, mixed>>
     */
    private function describeEvents(array $actual, array $expected): array
    {
        $out = [];
        foreach ($actual as $i => $event) {
            $delay = ($expected[$i] ?? [])['delayMs'] ?? null;
            if ($event['type'] === 'retry'
                && ($expected[$i]['type'] ?? null) === 'retry'
                && is_array($delay)
                && is_int($delay['min'] ?? null)
                && is_int($delay['max'] ?? null)
                && $delay['min'] <= $event['delayMs']
                && $event['delayMs'] < $delay['max']
            ) {
                $event['delayMs'] = $delay;
            }
            $out[] = $event;
        }

        return $out;
    }

    /**
     * Pretty JSON with object keys sorted, so `assertSame` compares values,
     * types and `{}` against `[]` exactly, and shows a readable diff.
     */
    private static function canonical(mixed $value): string
    {
        return json_encode(
            self::sortKeys($value),
            JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
        );
    }

    private static function sortKeys(mixed $value): mixed
    {
        if ($value instanceof \stdClass) {
            $fields = get_object_vars($value);
            ksort($fields);
            $out = new \stdClass();
            foreach ($fields as $name => $field) {
                $out->{$name} = self::sortKeys($field);
            }

            return $out;
        }
        if (is_array($value)) {
            if (!array_is_list($value)) {
                ksort($value);
            }

            return array_map(self::sortKeys(...), $value);
        }

        return $value;
    }
}
