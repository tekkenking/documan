<?php

declare(strict_types=1);

use Tekkenking\Documan\Ai\AiPrompt;
use Tekkenking\Documan\Ai\DocumanAiException;
use Tekkenking\Documan\Ai\Drivers\ClaudeDriver;

/*
|--------------------------------------------------------------------------
| The Claude driver, through the real Anthropic SDK, against a local
| stand-in for the API, so no request leaves the machine
|--------------------------------------------------------------------------
*/

beforeAll(function () {
    $socket = stream_socket_server('tcp://127.0.0.1:0');
    $port = (int) substr(strrchr(stream_socket_get_name($socket, false), ':'), 1);
    fclose($socket);

    $GLOBALS['claudeCapture'] = tempnam(sys_get_temp_dir(), 'documan_capture_');
    $GLOBALS['claudeServer'] = proc_open(
        [PHP_BINARY, '-S', "127.0.0.1:{$port}", __DIR__.'/../Support/fake-anthropic.php'],
        [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']],
        $pipes,
        null,
        ['DOCUMAN_FAKE_CAPTURE' => $GLOBALS['claudeCapture']],
    );
    $GLOBALS['claudeUrl'] = "http://127.0.0.1:{$port}";

    for ($i = 0; $i < 50 && !@fsockopen('127.0.0.1', $port); $i++) {
        usleep(100_000);
    }
});

afterAll(function () {
    proc_terminate($GLOBALS['claudeServer']);
    @unlink($GLOBALS['claudeCapture']);
});

function claudePrompt(): AiPrompt
{
    $schema = ['type' => 'object', 'properties' => ['describe' => ['type' => 'object']], 'required' => ['describe'], 'additionalProperties' => false];

    return new AiPrompt('the rules', 'describe the image', 'JPEGBYTES', 'image/jpeg', $schema);
}

it('sends the image, the rules and the JSON schema in the shape the API expects', function () {
    $driver = new ClaudeDriver(['api_key' => 'test-key', 'base_url' => $GLOBALS['claudeUrl'], 'effort' => 'low']);

    $answer = $driver->analyze(claudePrompt(), 'claude-opus-5-5');
    $sent = json_decode(file_get_contents($GLOBALS['claudeCapture']), true);

    expect($answer['describe']['alt'])->toBe('A red square on a black background')
        ->and($sent['model'])->toBe('claude-opus-5-5')
        ->and($sent['system'])->toBe('the rules')
        ->and($sent['messages'][0]['content'][0])->toBe(['type' => 'image', 'source' => ['type' => 'base64', 'data' => base64_encode('JPEGBYTES'), 'media_type' => 'image/jpeg']])
        ->and($sent['messages'][0]['content'][1])->toMatchArray(['type' => 'text', 'text' => 'describe the image'])
        ->and($sent['output_config']['effort'])->toBe('low')
        ->and($sent['output_config']['format']['type'])->toBe('json_schema')
        ->and($sent['output_config']['format']['schema']['required'])->toBe(['describe'])
        ->and($driver->lastUsage())->toBe(['input_tokens' => 1200, 'output_tokens' => 60]);
});

it('sends a PDF as a document block', function () {
    $driver = new ClaudeDriver(['api_key' => 'test-key', 'base_url' => $GLOBALS['claudeUrl']]);
    $schema = ['type' => 'object', 'properties' => ['describe' => ['type' => 'object']], 'required' => ['describe'], 'additionalProperties' => false];

    $driver->analyze(new AiPrompt('the rules', 'read it', '%PDF-1.4 test', AiPrompt::PDF, $schema), 'claude-opus-5-5');
    $sent = json_decode(file_get_contents($GLOBALS['claudeCapture']), true);

    expect($sent['messages'][0]['content'][0]['type'])->toBe('document')
        ->and($sent['messages'][0]['content'][0]['source'])->toEqualCanonicalizing(['type' => 'base64', 'data' => base64_encode('%PDF-1.4 test'), 'media_type' => 'application/pdf']);
});

it('reports a refusal as declined, with its category', function () {
    $driver = new ClaudeDriver(['api_key' => 'test-key', 'base_url' => $GLOBALS['claudeUrl'].'/refusal']);

    expect(fn () => $driver->analyze(claudePrompt(), 'claude-opus-5-5'))
        ->toThrow(DocumanAiException::class, 'declined to analyse the image: general_harms');
});
