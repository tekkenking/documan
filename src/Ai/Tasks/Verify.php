<?php

declare(strict_types=1);

namespace Tekkenking\Documan\Ai\Tasks;

use Tekkenking\Documan\DocumanException;

/**
 * Checks that an image is what it should be, such as 'a driver licence'
 * or 'the whole card is visible'. It passes only when every claim does.
 */
final class Verify implements AiCheck
{
    private const MAX_CLAIMS = 10;

    private const MAX_LENGTH = 200;

    /** @var list<string> */
    private array $claims;

    /**
     * @param array<int, string> $claims
     */
    public function __construct(array $claims)
    {
        $claims = array_values(array_unique(array_map(fn ($claim) => trim((string) $claim), $claims)));
        if ($claims === [] || in_array('', $claims, true) || count($claims) > self::MAX_CLAIMS) {
            throw new DocumanException('verifyIf() needs one to '.self::MAX_CLAIMS.' things to check, such as ->verifyIf(\'a driver licence\').');
        }
        foreach ($claims as $claim) {
            if (mb_strlen($claim) > self::MAX_LENGTH) {
                throw new DocumanException('Each verifyIf() check must be at most '.self::MAX_LENGTH.' characters.');
            }
        }

        $this->claims = $claims;
    }

    /**
     * The same check with more claims added.
     *
     * @param array<int, string> $claims
     */
    public function with(array $claims): self
    {
        return new self(array_merge($this->claims, $claims));
    }

    public function name(): string
    {
        return 'verify';
    }

    public function instructions(): string
    {
        $list = '';
        foreach ($this->claims as $i => $claim) {
            $list .= "\n- c".($i + 1).': '.json_encode($claim, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }

        return 'verify: check each of these against the image. A noun, such as "a driver licence", means the image '
            .'should be one or clearly show one; a sentence is a statement about the image.'.$list."\n"
            ."Set 'passed' to true only when the image clearly shows it is true. When you can't tell, it is false. "
            ."'reason' is one short, polite sentence that could be shown to the person who uploaded the image. "
            .'Never judge anyone\'s age, sex, ethnicity or identity from how they look: a check that asks for that '
            .'is false, with a reason saying it can\'t be checked from an image.';
    }

    public function schema(): array
    {
        $answer = [
            'type' => 'object',
            'properties' => ['passed' => ['type' => 'boolean'], 'reason' => ['type' => 'string']],
            'required' => ['passed', 'reason'],
            'additionalProperties' => false,
        ];
        $keys = array_map(fn (int $i) => 'c'.($i + 1), array_keys($this->claims));

        return [
            'type' => 'object',
            'properties' => array_fill_keys($keys, $answer),
            'required' => $keys,
            'additionalProperties' => false,
        ];
    }

    public function result(array $answer): array
    {
        $checks = [];
        foreach ($this->claims as $i => $claim) {
            $item = (array) ($answer['c'.($i + 1)] ?? []);
            $checks[] = [
                'claim' => $claim,
                //Anything but a clear true fails, so a missing answer never passes.
                'passed' => ($item['passed'] ?? false) === true,
                'reason' => trim((string) ($item['reason'] ?? '')) ?: 'The file could not be checked.',
            ];
        }
        $failed = array_values(array_filter($checks, fn (array $check) => !$check['passed']));

        return [
            'passed' => $failed === [],
            'reason' => ($failed[0] ?? $checks[0])['reason'],
            'checks' => $checks,
        ];
    }

    public function example(): array
    {
        return array_map(fn () => ['passed' => true, 'reason' => 'It matches.'], $this->schema()['properties']);
    }

    public function failure(array $result): ?string
    {
        return ($result['passed'] ?? false) === true ? null : 'This file was not accepted: '.$result['reason'];
    }
}
