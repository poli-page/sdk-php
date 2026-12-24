<?php

declare(strict_types=1);

namespace PoliPage\Tests\Contract;

/**
 * `contract.json` (format 4, README of poli-page/api-contract), read once per
 * process.
 */
final class ContractFile
{
    public const KNOWN_FORMAT_VERSION = 4;

    /** This SDK's name in `policy.cancellationSdks`. */
    public const SDK_NAME = 'php';

    /** @var array<string, self> */
    private static array $loaded = [];

    /**
     * @param array<array-key, mixed>      $policy
     * @param list<string>                 $kinds  the `kind` of every case, in order
     * @param array<string, ContractCase>  $sdkCases
     * @param array<array-key, mixed>      $document the whole file
     */
    private function __construct(
        public readonly array $policy,
        public readonly array $kinds,
        private readonly array $sdkCases,
        private readonly array $document,
    ) {
    }

    public static function load(string $path): self
    {
        return self::$loaded[$path] ??= self::read($path);
    }

    private static function read(string $path): self
    {
        $text = @file_get_contents($path);
        if ($text === false) {
            throw new ContractException(sprintf('POLI_CONTRACT=%s cannot be read', $path));
        }
        try {
            $assoc = json_decode($text, true, 512, JSON_THROW_ON_ERROR);
            // The same file decoded with objects, so a request body `{}` stays
            // distinct from `[]` when the test compares what went on the wire.
            $objects = json_decode($text, false, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new ContractException(sprintf('POLI_CONTRACT=%s is not JSON: %s', $path, $e->getMessage()), 0, $e);
        }
        if (!is_array($assoc) || !array_key_exists('formatVersion', $assoc) || !$objects instanceof \stdClass) {
            throw new ContractException($path . ' is not a contract.json: it has no formatVersion');
        }
        if ($assoc['formatVersion'] !== self::KNOWN_FORMAT_VERSION) {
            throw new ContractException(sprintf(
                'contract.json formatVersion %s is not supported (this test reads format %d): update tests/Contract',
                json_encode($assoc['formatVersion']),
                self::KNOWN_FORMAT_VERSION,
            ));
        }
        $policy = $assoc['policy'] ?? null;
        $cases = $assoc['cases'] ?? null;
        $caseObjects = $objects->cases ?? null;
        if (!is_array($policy) || !is_array($cases) || !array_is_list($cases) || !is_array($caseObjects)) {
            throw new ContractException('contract.json has no policy or no cases list');
        }

        $kinds = [];
        $sdkCases = [];
        foreach ($cases as $index => $case) {
            $object = $caseObjects[$index] ?? null;
            if (!is_array($case) || !$object instanceof \stdClass) {
                throw new ContractException(sprintf('cases[%d] is not an object', $index));
            }
            $kind = $case['kind'] ?? null;
            $kinds[] = is_string($kind) ? $kind : json_encode($kind, JSON_THROW_ON_ERROR);
            if ($kind !== 'sdk') {
                continue;
            }
            $sdkCase = new ContractCase($case, $object);
            if (isset($sdkCases[$sdkCase->id])) {
                throw new ContractException('Duplicate case id ' . $sdkCase->id);
            }
            $sdkCases[$sdkCase->id] = $sdkCase;
        }

        return new self($policy, $kinds, $sdkCases, $assoc);
    }

    /**
     * @return array<string, ContractCase>
     */
    public function sdkCases(): array
    {
        return $this->sdkCases;
    }

    public function sdkCase(string $id): ContractCase
    {
        return $this->sdkCases[$id] ?? throw new ContractException('the contract has no kind "sdk" case ' . json_encode($id));
    }

    public function runsCancellation(): bool
    {
        return in_array(self::SDK_NAME, $this->stringList('cancellationSdks'), true);
    }

    /**
     * Whether this SDK runs the case: `requires: "cancellation"` only in the
     * SDKs of `policy.cancellationSdks`.
     */
    public function runs(ContractCase $case): bool
    {
        return $case->requires !== 'cancellation' || $this->runsCancellation();
    }

    /**
     * @return list<string>
     */
    public function runningIds(): array
    {
        return array_values(array_map(
            static fn (ContractCase $case): string => $case->id,
            array_filter($this->sdkCases, fn (ContractCase $case): bool => $this->runs($case)),
        ));
    }

    /**
     * @return list<string>
     */
    public function stringList(string $policyField): array
    {
        $value = $this->policy[$policyField] ?? null;
        if (!is_array($value) || !array_is_list($value)) {
            throw new ContractException(sprintf('policy.%s is not a list', $policyField));
        }
        $out = [];
        foreach ($value as $item) {
            if (!is_string($item)) {
                throw new ContractException(sprintf('policy.%s holds a non-string', $policyField));
            }
            $out[] = $item;
        }

        return $out;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function sdkErrors(): array
    {
        $value = $this->policy['sdkErrors'] ?? null;
        if (!is_array($value)) {
            throw new ContractException('policy.sdkErrors is not an object');
        }
        $out = [];
        foreach ($value as $code => $entry) {
            if (!is_array($entry)) {
                throw new ContractException(sprintf('policy.sdkErrors.%s is not an object', $code));
            }
            $fields = [];
            foreach ($entry as $name => $field) {
                $fields[(string) $name] = $field;
            }
            $out[(string) $code] = $fields;
        }

        return $out;
    }

    /**
     * `sdkMethods`: the methods of every SDK, with the route each calls and
     * its params, name to whether it is required.
     *
     * @return list<array{method: string, route: string, params: array<string, bool>}>
     */
    public function sdkMethods(): array
    {
        $out = [];
        foreach ($this->rows('sdkMethods') as $row) {
            $params = [];
            foreach (is_array($row['params'] ?? null) ? $row['params'] : [] as $param) {
                if (!is_array($param) || !is_string($param['name'] ?? null)) {
                    throw new ContractException('contract.json: a param of sdkMethods has no name');
                }
                $params[$param['name']] = ($param['required'] ?? null) === true;
            }
            $out[] = ['method' => self::text($row, 'method'), 'route' => self::text($row, 'route'), 'params' => $params];
        }

        return $out;
    }

    /**
     * The methods each SDK builds on its own on top of the API's.
     *
     * @return list<string>
     */
    public function localHelpers(): array
    {
        $value = $this->document['localHelpers'] ?? null;
        if (!is_array($value)) {
            throw new ContractException('contract.json has no localHelpers list');
        }

        return array_values(array_filter($value, is_string(...)));
    }

    /**
     * The codes the API answers on a route (`POST /v1/render`), those of every
     * route (`*`) included.
     *
     * @return list<string>
     */
    public function routeCodes(string $route): array
    {
        $codes = [];
        foreach ($this->rows('errors') as $row) {
            $of = self::text($row, 'method') . ' ' . self::text($row, 'route');
            if ($of === $route || $of === '* *') {
                $codes[] = self::text($row, 'code');
            }
        }

        return array_values(array_unique($codes));
    }

    /** Whether the success answer of the route has a JSON body. */
    public function answersJson(string $route): bool
    {
        foreach ($this->rows('routes') as $row) {
            if (self::text($row, 'method') . ' ' . self::text($row, 'path') !== $route) {
                continue;
            }
            foreach (is_array($row['responses'] ?? null) ? $row['responses'] : [] as $response) {
                if (is_array($response) && is_array($response['body'] ?? null)) {
                    $status = $response['status'] ?? null;
                    if (is_int($status) && $status < 300 && ($response['body']['kind'] ?? null) === 'json') {
                        return true;
                    }
                }
            }

            return false;
        }
        throw new ContractException('contract.json has no route ' . $route);
    }

    /**
     * Every code of the contract this SDK knows: the SDKs' own (`aborted` only
     * with cancellation), the API's and the reserved ones.
     *
     * @return list<string>
     */
    public function codes(): array
    {
        $sdk = array_keys($this->sdkErrors());
        if (!$this->runsCancellation()) {
            $sdk = array_diff($sdk, ['aborted']);
        }
        $codes = $sdk;
        foreach ([$this->policy['apiCodes'] ?? null, $this->document['reservedCodes'] ?? null] as $value) {
            if (!is_array($value)) {
                throw new ContractException('contract.json has no policy.apiCodes or reservedCodes object');
            }
            array_push($codes, ...array_map(strval(...), array_keys($value)));
        }

        return array_values(array_unique($codes));
    }

    public function downloadNetworkMessage(): string
    {
        return $this->downloadMessage('networkMessage');
    }

    public function downloadTimeoutMessage(): string
    {
        return $this->downloadMessage('timeoutMessage');
    }

    /**
     * `policy.implStatusForSdkCode`: the status an integration answers with
     * for an SDK code, the `status` of `toPayload()`.
     *
     * @return array<string, int>
     */
    public function implStatusForSdkCode(): array
    {
        $value = $this->policy['implStatusForSdkCode'] ?? null;
        if (!is_array($value)) {
            throw new ContractException('policy.implStatusForSdkCode is not an object');
        }
        $out = [];
        foreach ($value as $code => $status) {
            if (!is_int($status)) {
                throw new ContractException(sprintf('policy.implStatusForSdkCode.%s is not an integer', $code));
            }
            $out[(string) $code] = $status;
        }

        return $out;
    }

    /**
     * @return list<array<array-key, mixed>>
     */
    private function rows(string $field): array
    {
        $value = $this->document[$field] ?? null;
        if (!is_array($value) || !array_is_list($value)) {
            throw new ContractException(sprintf('contract.json: %s is not a list', $field));
        }

        return array_map(
            static fn (mixed $row): array => is_array($row)
                ? $row
                : throw new ContractException(sprintf('contract.json: an entry of %s is not an object', $field)),
            $value,
        );
    }

    /**
     * @param array<array-key, mixed> $row
     */
    private static function text(array $row, string $field): string
    {
        $value = $row[$field] ?? null;

        return is_string($value) ? $value : throw new ContractException('contract.json: an entry has no ' . $field);
    }

    private function downloadMessage(string $field): string
    {
        $message = $this->sdkErrors()['DOWNLOAD_FAILED'][$field] ?? null;
        if (!is_string($message)) {
            throw new ContractException('policy.sdkErrors.DOWNLOAD_FAILED has no ' . $field);
        }

        return $message;
    }
}
