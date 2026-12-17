<?php
declare(strict_types=1);

namespace Isklad\MyorderCartWidgetMiddleware\ApiClient;

use DateTimeImmutable;
use Isklad\MyorderCartWidgetMiddleware\IskladEnv;

final class ApiClient
{
    private IskladEnv $env;
    private ApiClientTokenStorage $clientTokenStorage;
    private string $clientToken = '';

    /**
     * @throws ApiError
     */
    public function __construct(IskladEnv $env)
    {
        $this->env = $env;
        $this->clientTokenStorage = new ApiClientTokenStorage($env);
        $this->clientToken = $this->getClientToken();
    }

    /**
     * @throws ApiError
     */
    public function get(string $url): array
    {
        return $this->customRequest('GET', $url, null);
    }

    /**
     * @param array|string $data - json string or array that will be encoded as json.
     * @throws ApiError
     */
    public function post(string $url, $data): array
    {
        return $this->customRequest('POST', $url, $data);
    }

    /**
     * @param array|string $data - json string or array that will be encoded as json.
     * @throws ApiError
     */
    public function put(string $url, $data): array
    {
        return $this->customRequest('PUT', $url, $data);
    }

    /**
     * @param array|string $data - json string or array that will be encoded as json.
     * @throws ApiError
     */
    public function patch(string $url, $data): array
    {
        return $this->customRequest('PATCH', $url, $data);
    }

    /**
     * @throws ApiError
     */
    public function delete(string $url): array
    {
        return $this->customRequest('DELETE', $url, null);
    }

    /**
     * @param array|string $data - json string or array that will be encoded as json.
     * @throws ApiError
     */
    public function customRequest(string $method, string $url, $data): array
    {
        $ch = $this->getCurlHandle($url);
        if ('GET' !== $method) {
            curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);
            if (is_array($data)) {
                $data = json_encode($data);
            }
            if ($data) {
                curl_setopt($ch, CURLOPT_POSTFIELDS, $data);
            }
        }

        return $this->handleResponse($ch);
    }

    public function fetchDeviceIdentity(): string
    {
        $url = $this->env->getIskladApiDeviceIdentityRequestUrl();
        $data = [
            'redirectUrlTemplate' => $this->env->getIdentityRedirectUrlTemplate(),
        ];

        /** @var array{redirectUrlTemplate:string, deviceIdentityRequest:string} $response */
        $response = $this->post($url, $data);

        return $response['deviceIdentityRequest'];
    }

    /**
     * @throws ApiError
     */
    private function getClientToken(): string
    {
        $tokenDto = $this->clientTokenStorage->getSavedTokenDto();
        $expireAt = new DateTimeImmutable($tokenDto['expireAt']);
        $inFewHours = new DateTimeImmutable('now + 10 hours');
        if ($expireAt < $inFewHours) {
            $tokenDto = $this->fetchAccessToken();
            $this->clientTokenStorage->saveToken($tokenDto);
        }

        return $tokenDto['accessToken'];
    }

    /**
     * @return array{accessToken:string, expireAt:string}
     * @throws ApiError
     */
    private function fetchAccessToken(): array
    {
        $url = $this->env->getClientTokenUrl();
        $data = [
            'clientId' => $this->env->getClientId(),
            'clientSecret' => $this->env->getClientSecret(),
        ];

        /** @var array{accessToken:string, expireAt:string} $tokenDto */
        $tokenDto = $this->post($url, $data);

        return $tokenDto;
    }

    /**
     * @return resource
     */
    private function getCurlHandle(string $url)
    {
        $ch = curl_init($url);
        $headers = ['Content-Type: application/json',];
        if ($this->clientToken) {
            $headers[] = 'Authorization: Bearer ' . $this->clientToken;
        }
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        // The access token must not follow a redirect to another host, nor go over another protocol.
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
        curl_setopt($ch, CURLOPT_PROTOCOLS, CURLPROTO_HTTP | CURLPROTO_HTTPS);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        // Without these curl waits up to 300 s to connect and has no limit on the whole request.
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
        curl_setopt($ch, CURLOPT_TIMEOUT, 15);

        return $ch;
    }

    /**
     * @param resource $ch
     * @throws ApiError
     */
    private function handleResponse($ch): array
    {
        $response = curl_exec($ch);

        if (curl_errno($ch)) {
            $error = curl_error($ch);
            curl_close($ch);
            throw new ApiError(0, 'Request error:' . $error);
        }
        $responseStatus = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        $responseData = json_decode($response, true) ?? [];

        if ($responseStatus >= 400) {
            $error = $responseData['error'] ?? '';
            throw new ApiError($responseStatus, 'Request failed with status ' . $responseStatus . '. ' . $error);
        }

        return $responseData;
    }
}
