<?php
namespace Grav\Plugin\SupaBird;

/**
 * Small client for the SupaBird REST API (https://api.supabird.io/v1/docs). Needs ext-curl.
 * The key is only ever sent to the API address below, redirects are not followed, and it is never logged.
 */
class Client
{
    const BASE = 'https://api.supabird.io';

    private $key;
    private $base;
    private $transport;

    /**
     * @param string        $key
     * @param string|null   $base      Server environment override (SUPABIRD_API_URL), for testing.
     * @param callable|null $transport fn($method, $url, array $headers, $body): array [status, body]. For tests.
     */
    public function __construct($key, $base = null, $transport = null)
    {
        $this->key = preg_replace('/[^\x21-\x7E]/', '', (string) $key); // no spaces or line breaks in a header
        $this->base = rtrim($base ?: self::BASE, '/');
        $this->transport = $transport ?: array($this, 'curl');
    }

    public function me()
    {
        return $this->request('GET', '/v1/me');
    }

    public function createDraft(array $body)
    {
        return $this->request('POST', '/v1/drafts', $body);
    }

    /** Schedules in the next free slot of the SupaBird calendar. Answers 201, or 202 while it is still working. */
    public function schedule(array $body)
    {
        $body['next_slot'] = true;

        return $this->request('POST', '/v1/posts', $body);
    }

    /**
     * @return array the decoded answer
     * @throws ApiException
     */
    private function request($method, $path, $body = null)
    {
        if ($this->key === '') {
            throw new ApiException('No API key. Add it in the SupaBird plugin settings.', 0, 'missing_key');
        }
        $headers = array('Authorization: Bearer ' . $this->key, 'Accept: application/json', 'User-Agent: supabird-grav-plugin');
        $payload = null;
        if ($body !== null) {
            $headers[] = 'Content-Type: application/json';
            $payload = json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        }
        list($status, $raw) = call_user_func($this->transport, $method, $this->base . $path, $headers, $payload);
        $data = json_decode((string) $raw, true);
        if ($status >= 200 && $status < 300) {
            return is_array($data) ? $data : array();
        }
        $code = isset($data['error']) ? (string) $data['error'] : 'error';
        $message = isset($data['message']) ? (string) $data['message'] : '';
        if ($status === 0) {
            // 'not_sent' means no connection was made; anything else may have arrived.
            $code = $raw === 'not_sent' ? 'no_connection' : 'no_answer';
            $message = $code === 'no_connection' ? 'Could not reach SupaBird.' : 'No answer from SupaBird.';
        } elseif ($status === 401) {
            $message = 'SupaBird did not accept the API key.';
        } elseif ($status === 402) {
            $message = 'SupaBird Pro or trial needed.';
        } elseif ($status === 429) {
            $message = 'SupaBird asked to slow down (too many requests). Save the page again in a minute.';
        } elseif ($code === 'social_set_required') {
            $message = 'Your account has several social sets: enter one in the plugin settings ("Social set").';
        } elseif ($message === '') {
            $message = 'SupaBird answered with an error (' . $status . ').';
        }
        throw new ApiException($message, $status, $code);
    }

    private function curl($method, $url, array $headers, $body)
    {
        $curl = curl_init($url);
        $options = array(
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 15,
        );
        if ($body !== null) {
            $options[CURLOPT_POSTFIELDS] = $body;
        }
        curl_setopt_array($curl, $options);
        $response = curl_exec($curl);
        $status = $response === false ? 0 : (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);

        $notSent = array(CURLE_COULDNT_RESOLVE_HOST, CURLE_COULDNT_CONNECT, CURLE_SSL_CONNECT_ERROR, 60); // 60: certificate not accepted
        if ($response === false) {
            return array(0, in_array(curl_errno($curl), $notSent, true) ? 'not_sent' : '');
        }

        return array($status, $response);
    }
}
