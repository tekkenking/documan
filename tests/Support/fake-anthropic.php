<?php

/*
 * A stand-in for Anthropic's Messages API, run with PHP's built-in server
 * by ClaudeDriverTest. It saves each request body to the file named in
 * DOCUMAN_FAKE_CAPTURE and answers like the API does. A path starting with
 * /refusal answers with a refusal instead.
 */

$body = (string) file_get_contents('php://input');
file_put_contents((string) getenv('DOCUMAN_FAKE_CAPTURE'), $body);

$refused = str_starts_with((string) ($_SERVER['REQUEST_URI'] ?? ''), '/refusal');
$answer = json_encode(['describe' => ['alt' => 'A red square on a black background', 'description' => 'A red square.', 'tags' => ['red', 'square']]]);

header('Content-Type: application/json');
echo json_encode([
    'id' => 'msg_test',
    'type' => 'message',
    'role' => 'assistant',
    'model' => json_decode($body, true)['model'] ?? 'unknown',
    'content' => $refused ? [] : [['type' => 'text', 'text' => $answer]],
    'stop_reason' => $refused ? 'refusal' : 'end_turn',
    'stop_sequence' => null,
    'stop_details' => $refused ? ['type' => 'refusal', 'category' => 'general_harms', 'explanation' => 'declined'] : null,
    'usage' => ['input_tokens' => 1200, 'output_tokens' => 60],
]);
