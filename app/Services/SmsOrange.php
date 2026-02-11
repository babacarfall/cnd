<?php
declare(strict_types=1);

namespace App\Services;

final class SmsOrange {
  public static function token(): ?string {
    $clientId = env('ORANGE_CLIENT_ID', '');
    $secret   = env('ORANGE_CLIENT_SECRET', '');
    if ($clientId === '' || $secret === '') return null;

    $ch = curl_init('https://api.orange.com/oauth/v3/token');
    curl_setopt_array($ch, [
      CURLOPT_RETURNTRANSFER => true,
      CURLOPT_POST           => true,
      CURLOPT_HTTPHEADER     => [
        'Authorization: Basic ' . base64_encode("$clientId:$secret"),
        'Content-Type: application/x-www-form-urlencoded'
      ],
      CURLOPT_POSTFIELDS     => 'grant_type=client_credentials',
      CURLOPT_TIMEOUT        => 10,
    ]);
    $resp = curl_exec($ch);
    $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($status === 200 && ($data = json_decode((string)$resp, true))) {
      return $data['access_token'] ?? null;
    }
    return null;
  }

  public static function send(string $phoneE164, string $message, string $token): bool {
    $sender = env('ORANGE_SENDER_MSISDN', '+221000000000');
    if (!preg_match('/^\+\d{6,15}$/', $phoneE164)) return false;

    $payload = json_encode([
      'outboundSMSMessageRequest' => [
        'address'                => ["tel:$phoneE164"],
        'senderAddress'          => "tel:$sender",
        'outboundSMSTextMessage' => ['message' => $message]
      ]
    ], JSON_UNESCAPED_UNICODE);

    $senderEsc = rawurlencode("tel:$sender");
    $url = "https://api.orange.com/smsmessaging/v1/outbound/{$senderEsc}/requests";

    $ch = curl_init($url);
    curl_setopt_array($ch, [
      CURLOPT_RETURNTRANSFER => True,
      CURLOPT_POST           => True,
      CURLOPT_HTTPHEADER     => [
        "Authorization: Bearer $token",
        "Content-Type: application/json"
      ],
      CURLOPT_POSTFIELDS     => $payload,
      CURLOPT_TIMEOUT        => 10,
    ]);
    curl_exec($ch);
    $http = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return ($http === 201 or $http === 200);
  }
}