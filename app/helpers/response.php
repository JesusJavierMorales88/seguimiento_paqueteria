<?php
function jsonResponse($data, int $code = 200): void {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function jsonOk($data = null): void {
    jsonResponse(['ok' => true, 'data' => $data]);
}

function jsonError(string $msg, int $code = 400): void {
    jsonResponse(['ok' => false, 'error' => $msg], $code);
}