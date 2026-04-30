<?php

declare(strict_types=1);

namespace SimpleWire\Request;

use InvalidArgumentException;

enum HttpMethod: string
{
    case GET = 'get';
    case POST = 'post';
    case PUT = 'put';
    case DELETE = 'delete';
    case PATCH = 'patch';
    case HEAD = 'head';
    case OPTIONS = 'options';
}

enum AcceptType: string
{
    case HTML = 'html';
    case JSON = 'json';
    case XML = 'xml';
}

class Request
{
    /** @var \ProcessWire\ProcessWire */
    protected $wire;

    private readonly array $serverHeaders;
    private readonly array $requestParams;
    private readonly array $cookies;
    private readonly array $session;
    private readonly array $files;
    private ?string $rawBody = null;

    private const SERVER_KEYS = [
        'CONTENT_TYPE', 'CONTENT_LENGTH', 'CONTENT_MD5',
        'REQUEST_METHOD', 'REQUEST_URI', 'REMOTE_ADDR',
        'HTTPS', 'SERVER_NAME', 'SERVER_PORT',
    ];

    public function __construct(\ProcessWire\ProcessWire $wire)
    {
        $this->wire = $wire;
        $this->cookies = $_COOKIE;
        $this->session = $_SESSION ?? [];
        $this->files = $_FILES;
        $this->serverHeaders = $this->getAllServerHeaders();
        $this->requestParams = $this->getAllRequestParams();
    }

    // ==================
    // HTTP METHOD DETECTION
    // ==================

    public function getMethod(): ?HttpMethod
    {
        $method = $this->serverHeaders['Request-Method'] ?? null;
        if ($method === null) return null;

        $method = strtolower($this->wire->sanitizer->string($method));
        return HttpMethod::tryFrom($method);
    }

    public function isMethod(HttpMethod|string $method): bool
    {
        if (is_string($method)) {
            $original = $method;
            $method = HttpMethod::tryFrom(strtolower($method));
            if ($method === null) {
                throw new InvalidArgumentException("Invalid HTTP method: $original");
            }
        }

        return match ($method) {
            HttpMethod::GET => $this->isGet(),
            HttpMethod::POST => $this->isPost(),
            HttpMethod::PUT => $this->isPut(),
            HttpMethod::DELETE => $this->isDelete(),
            HttpMethod::PATCH => $this->isPatch(),
            HttpMethod::HEAD => $this->isHead(),
            HttpMethod::OPTIONS => $this->isOptions(),
        };
    }

    public function isGet(): bool
    {
        return $this->is('get');
    }

    public function isPost(): bool
    {
        return $this->is('post');
    }

    public function isPut(): bool
    {
        return $this->is('put');
    }

    public function isDelete(): bool
    {
        return $this->is('delete');
    }

    public function isPatch(): bool
    {
        return $this->is('patch');
    }

    public function isHead(): bool
    {
        return $this->is('head');
    }

    public function isOptions(): bool
    {
        return $this->is('options');
    }

    public function isHtmx(): bool
    {
        return $this->hasHeader('Hx-Request');
    }

    public function isBoosted(): bool
    {
        return $this->hasHeader('Hx-Boosted');
    }

    public function isAjax(): bool
    {
        $requestWith = $this->header('X-Requested-With');
        return $requestWith !== null && strtolower($requestWith) === 'xmlhttprequest';
    }

    public function is(string $key): bool
    {
        $method = $this->getMethod()?->value;

        return match (strtolower($key)) {
            'get', 'post', 'put', 'delete', 'patch', 'head', 'options' => $key === $method,
            'htmx' => $this->isHtmx(),
            'boosted' => $this->isBoosted(),
            'ajax' => $this->isAjax(),
            default => false,
        };
    }

    // ==================
    // INPUT HANDLING
    // ==================

    public function input(string $key = ''): mixed
    {
        if ($key === '') return $this->requestParams;

        $param = $this->requestParams[$key] ?? null;
        return is_string($param) ? trim($param) : $param;
    }

    public function has(array|string $keys): bool
    {
        $keys = is_array($keys) ? $keys : [$keys];

        foreach ($keys as $key) {
            if (!array_key_exists($key, $this->requestParams)) {
                return false;
            }
        }
        return true;
    }

    public function hasAny(array $keys): bool
    {
        foreach ($keys as $key) {
            if (array_key_exists($key, $this->requestParams)) {
                return true;
            }
        }
        return false;
    }

    public function filled(array|string $keys): bool
    {
        $keys = is_array($keys) ? $keys : [$keys];

        foreach ($keys as $key) {
            $value = $this->input($key);
            if (empty($value)) return false;
        }
        return true;
    }

    public function anyFilled(array $keys): bool
    {
        foreach ($keys as $key) {
            $value = $this->input($key);
            if (!empty($value)) return true;
        }
        return false;
    }

    public function only(array $keys): array
    {
        return array_intersect_key($this->requestParams, array_flip($keys));
    }

    public function except(array|string $keys): array
    {
        $keys = is_array($keys) ? $keys : [$keys];
        return array_diff_key($this->requestParams, array_flip($keys));
    }

    public function missing(string $key): bool
    {
        return !$this->has($key);
    }

    public function merge(array $input): array
    {
        return array_merge($this->requestParams, $input);
    }

    public function mergeIfMissing(array $input): array
    {
        return array_merge($input, $this->requestParams);
    }

    public function whenHas(string $key, callable $callback, ?callable $default = null): mixed
    {
        if ($this->has($key)) {
            return $callback($this->input($key));
        }
        return $default ? $default() : null;
    }

    public function whenFilled(string $key, callable $callback, ?callable $default = null): mixed
    {
        if ($this->filled($key)) {
            return $callback($this->input($key));
        }
        return $default ? $default() : null;
    }

    // ==================
    // SPECIFIC INPUT TYPES
    // ==================

    public function query(string $key = ''): mixed
    {
        if ($key === '') return $_GET;
        return $_GET[$key] ?? null;
    }

    public function post(string $key = ''): mixed
    {
        if ($key === '') return $_POST;
        return $_POST[$key] ?? null;
    }

    public function cookie(string $key = ''): mixed
    {
        if ($key === '') return $this->cookies;
        return $this->cookies[$key] ?? null;
    }

    public function session(string $key = ''): mixed
    {
        if ($key === '') return $this->session;
        return $this->session[$key] ?? null;
    }

    public function file(string $key = ''): mixed
    {
        if ($key === '') return $this->files;
        return $this->files[$key] ?? null;
    }

    public function hasFile(string $key): bool
    {
        return isset($this->files[$key]) &&
               is_array($this->files[$key]) &&
               $this->files[$key]['error'] !== UPLOAD_ERR_NO_FILE;
    }

    // ==================
    // SANITIZED INPUT
    // ==================

    public function string(string $key): ?string
    {
        $value = $this->input($key);
        return $value !== null ? $this->sanitize('text', $value) : null;
    }

    public function integer(string $key): ?int
    {
        $value = $this->input($key);
        return $value !== null ? (int)$this->sanitize('int', $value) : null;
    }

    public function float(string $key): ?float
    {
        $value = $this->input($key);
        return $value !== null ? (float)$this->sanitize('float', $value) : null;
    }

    public function boolean(string $key): bool
    {
        $value = $this->input($key);
        return filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }

    public function email(string $key): ?string
    {
        $value = $this->input($key);
        return $value !== null ? $this->sanitize('email', $value) : null;
    }

    public function urlInput(string $key): ?string
    {
        $value = $this->input($key);
        return $value !== null ? $this->sanitize('url', $value) : null;
    }

    public function array(string $key): array
    {
        $value = $this->input($key);
        return is_array($value) ? $value : [];
    }

    public function date(string $key, string $format = 'Y-m-d'): ?string
    {
        $value = $this->input($key);
        if ($value === null) return null;

        $timestamp = strtotime($value);
        return $timestamp !== false ? date($format, $timestamp) : null;
    }

    public function enum(string $key, string $enumClass): mixed
    {
        $value = $this->input($key);
        if ($value === null) return null;

        if (enum_exists($enumClass)) {
            return $enumClass::tryFrom($value);
        }
        return null;
    }

    // ==================
    // JSON HANDLING
    // ==================

    public function json(string $key = '', bool $assoc = true): mixed
    {
        if ($this->rawBody === null) {
            $this->rawBody = file_get_contents('php://input') ?: '';
        }

        $data = json_decode($this->rawBody, $assoc);

        if ($key === '') return $data;

        if ($assoc && is_array($data)) {
            return $data[$key] ?? null;
        }

        return $data?->$key ?? null;
    }

    public function isJson(): bool
    {
        $contentType = $this->header('Content-Type');
        return $contentType !== null && str_contains(strtolower($contentType), 'application/json');
    }

    // ==================
    // HEADERS
    // ==================

    public function header(string $key): ?string
    {
        return $this->serverHeaders[$key] ?? null;
    }

    public function headers(): array
    {
        return $this->serverHeaders;
    }

    public function hasHeader(string $key): bool
    {
        return array_key_exists($key, $this->serverHeaders);
    }

    public function bearerToken(): ?string
    {
        $header = $this->header('Authorization');
        if ($header && str_starts_with($header, 'Bearer ')) {
            return substr($header, 7);
        }
        return null;
    }

    // ==================
    // CONTENT NEGOTIATION
    // ==================

    public function accepts(string|array $contentTypes): bool
    {
        $contentTypes = is_array($contentTypes) ? $contentTypes : [$contentTypes];
        $accept = $this->header('Accept') ?? '';

        foreach ($contentTypes as $type) {
            if (str_contains($accept, $type)) {
                return true;
            }
        }
        return false;
    }

    public function acceptsHtml(): bool
    {
        return $this->accepts('text/html');
    }

    public function acceptsJson(): bool
    {
        return $this->accepts('application/json');
    }

    public function acceptsXml(): bool
    {
        return $this->accepts(['application/xml', 'text/xml']);
    }

    public function prefers(array $contentTypes): ?string
    {
        $accept = $this->header('Accept') ?? '';

        foreach ($contentTypes as $type) {
            if (str_contains($accept, $type)) {
                return $type;
            }
        }
        return null;
    }

    public function preferredFormat(): AcceptType
    {
        if ($this->acceptsJson()) return AcceptType::JSON;
        if ($this->acceptsXml()) return AcceptType::XML;
        return AcceptType::HTML;
    }

    public function wantsJson(): bool
    {
        return $this->acceptsJson() || $this->isJson();
    }

    public function expectsJson(): bool
    {
        return $this->wantsJson() || $this->isAjax();
    }

    // ==================
    // URL & PATH INFO
    // ==================

    public function requestUrl(): string
    {
        return $this->serverHeaders['Request-Uri'] ?? '';
    }

    public function url(): string
    {
        return $this->requestUrl();
    }

    public function fullUrl(): string
    {
        $protocol = $this->isSecure() ? 'https://' : 'http://';
        $host = $this->host();
        $uri = $this->requestUrl();
        return $protocol . $host . $uri;
    }

    public function path(): string
    {
        $uri = $this->requestUrl();
        return parse_url($uri, PHP_URL_PATH) ?? '/';
    }

    public function decodedPath(): string
    {
        return rawurldecode($this->path());
    }

    public function host(): string
    {
        return $this->serverHeaders['Host'] ?? '';
    }

    public function httpHost(): string
    {
        return $this->serverHeaders['Host'] ?? '';
    }

    public function schemeAndHttpHost(): string
    {
        return ($this->isSecure() ? 'https://' : 'http://') . $this->httpHost();
    }

    // ==================
    // REQUEST CHARACTERISTICS
    // ==================

    public function isSecure(): bool
    {
        $https = $this->serverHeaders['Https'] ?? '';
        return !empty($https) && strtolower($https) !== 'off';
    }

    public function ip(): ?string
    {
        $keys = [
            'X-Forwarded-For',
            'X-Real-Ip',
            'Client-Ip',
            'Remote-Addr'
        ];

        foreach ($keys as $key) {
            $ip = $this->header($key);
            if ($ip) {
                if (str_contains($ip, ',')) {
                    $ip = trim(explode(',', $ip)[0]);
                }
                if (filter_var($ip, FILTER_VALIDATE_IP)) {
                    return $ip;
                }
            }
        }

        return null;
    }

    public function ips(): array
    {
        $forwardedFor = $this->header('X-Forwarded-For');
        if ($forwardedFor) {
            return array_map('trim', explode(',', $forwardedFor));
        }

        $ip = $this->ip();
        return $ip ? [$ip] : [];
    }

    public function userAgent(): ?string
    {
        return $this->header('User-Agent');
    }

    // ==================
    // VALIDATION
    // ==================

    public function validate(array $rules, array $messages = []): array
    {
        $errors = [];

        $fileRules = ['file', 'image', 'mimes', 'max_size'];

        foreach ($rules as $field => $fieldRules) {
            $fieldRules = is_string($fieldRules) ? explode('|', $fieldRules) : $fieldRules;
            $hasFileRule = (bool) array_intersect(
                array_map(fn($r) => explode(':', $r, 2)[0], $fieldRules),
                $fileRules
            );
            $value = $hasFileRule ? $this->file($field) : $this->input($field);

            $nullable = in_array('nullable', $fieldRules);
            if ($nullable && ($value === null || $value === '')) {
                continue;
            }

            foreach ($fieldRules as $rule) {
                $error = $this->validateRule($field, $value, $rule, $messages);
                if ($error !== null) {
                    $errors[$field][] = $error;
                }
            }
        }

        if (!empty($errors)) {
            throw new \InvalidArgumentException(json_encode($errors));
        }

        return $this->only(array_keys($rules));
    }

    public function validated(array $rules, array $messages = []): array
    {
        return $this->validate($rules, $messages);
    }

    public function safe(array $rules, array $messages = []): array
    {
        try {
            return $this->validate($rules, $messages);
        } catch (\InvalidArgumentException) {
            return [];
        }
    }

    private function validateRule(string $field, mixed $value, string $rule, array $messages): ?string
    {
        $ruleParts = explode(':', $rule, 2);
        $ruleName = $ruleParts[0];
        $ruleParam = $ruleParts[1] ?? null;

        return match ($ruleName) {
            // Required & Presence
            'required' => empty($value) ?
                ($messages["{$field}.required"] ?? "{$field} is required") : null,

            'nullable' => null,

            // String Validations
            'email' => !filter_var($value, FILTER_VALIDATE_EMAIL) ?
                ($messages["{$field}.email"] ?? "{$field} must be a valid email") : null,

            'url' => !filter_var($value, FILTER_VALIDATE_URL) ?
                ($messages["{$field}.url"] ?? "{$field} must be a valid URL") : null,

            'alpha' => !ctype_alpha((string)$value) ?
                ($messages["{$field}.alpha"] ?? "{$field} must contain only letters") : null,

            'alpha_num' => !ctype_alnum(str_replace(['-', '_'], '', (string)$value)) ?
                ($messages["{$field}.alpha_num"] ?? "{$field} must be alphanumeric") : null,

            'string' => !is_string($value) ?
                ($messages["{$field}.string"] ?? "{$field} must be a string") : null,

            // Numeric Validations
            'numeric' => !is_numeric($value) ?
                ($messages["{$field}.numeric"] ?? "{$field} must be numeric") : null,

            'integer' => !filter_var($value, FILTER_VALIDATE_INT) ?
                ($messages["{$field}.integer"] ?? "{$field} must be an integer") : null,

            'decimal' => !is_numeric($value) || !str_contains((string)$value, '.') ?
                ($messages["{$field}.decimal"] ?? "{$field} must be a decimal number") : null,

            // Size & Length Validations
            'min' => $ruleParam !== null && strlen((string)$value) < (int)$ruleParam ?
                ($messages["{$field}.min"] ?? "{$field} must be at least {$ruleParam} characters") : null,

            'max' => $ruleParam !== null && strlen((string)$value) > (int)$ruleParam ?
                ($messages["{$field}.max"] ?? "{$field} must not exceed {$ruleParam} characters") : null,

            'between' => (function() use ($value, $ruleParam, $field, $messages): ?string {
                if ($ruleParam === null) return null;
                [$min, $max] = explode(',', $ruleParam);
                $length = strlen((string)$value);
                return ($length < (int)$min || $length > (int)$max) ?
                    ($messages["{$field}.between"] ?? "{$field} must be between {$min} and {$max} characters") : null;
            })(),

            'size' => $ruleParam !== null && strlen((string)$value) !== (int)$ruleParam ?
                ($messages["{$field}.size"] ?? "{$field} must be exactly {$ruleParam} characters") : null,

            // Comparison Validations
            'gt' => $ruleParam !== null && (float)$value <= (float)$ruleParam ?
                ($messages["{$field}.gt"] ?? "{$field} must be greater than {$ruleParam}") : null,

            'gte' => $ruleParam !== null && (float)$value < (float)$ruleParam ?
                ($messages["{$field}.gte"] ?? "{$field} must be greater than or equal to {$ruleParam}") : null,

            'lt' => $ruleParam !== null && (float)$value >= (float)$ruleParam ?
                ($messages["{$field}.lt"] ?? "{$field} must be less than {$ruleParam}") : null,

            'lte' => $ruleParam !== null && (float)$value > (float)$ruleParam ?
                ($messages["{$field}.lte"] ?? "{$field} must be less than or equal to {$ruleParam}") : null,

            // Pattern Validations
            'regex' => $ruleParam !== null && !preg_match($ruleParam, (string)$value) ?
                ($messages["{$field}.regex"] ?? "{$field} format is invalid") : null,

            // Date Validations
            'date' => !strtotime((string)$value) ?
                ($messages["{$field}.date"] ?? "{$field} must be a valid date") : null,

            'date_format' => $ruleParam !== null && !$this->validateDateFormat($value, $ruleParam) ?
                ($messages["{$field}.date_format"] ?? "{$field} must match format {$ruleParam}") : null,

            'before' => $ruleParam !== null && strtotime((string)$value) >= strtotime($ruleParam) ?
                ($messages["{$field}.before"] ?? "{$field} must be before {$ruleParam}") : null,

            'after' => $ruleParam !== null && strtotime((string)$value) <= strtotime($ruleParam) ?
                ($messages["{$field}.after"] ?? "{$field} must be after {$ruleParam}") : null,

            // Boolean Validations
            'boolean' => !in_array($value, [true, false, 0, 1, '0', '1', 'true', 'false'], true) ?
                ($messages["{$field}.boolean"] ?? "{$field} must be true or false") : null,

            'accepted' => !in_array($value, [true, 1, '1', 'yes', 'on', 'true'], true) ?
                ($messages["{$field}.accepted"] ?? "{$field} must be accepted") : null,

            // Array Validations
            'array' => !is_array($value) ?
                ($messages["{$field}.array"] ?? "{$field} must be an array") : null,

            'in' => $ruleParam !== null && !in_array($value, explode(',', $ruleParam), true) ?
                ($messages["{$field}.in"] ?? "{$field} must be one of: {$ruleParam}") : null,

            'not_in' => $ruleParam !== null && in_array($value, explode(',', $ruleParam), true) ?
                ($messages["{$field}.not_in"] ?? "{$field} cannot be one of: {$ruleParam}") : null,

            // File Validations
            'file' => empty($value) || !is_array($value) || !isset($value['tmp_name']) ?
                ($messages["{$field}.file"] ?? "{$field} must be a file") : null,

            'image' => !$this->validateImage($value) ?
                ($messages["{$field}.image"] ?? "{$field} must be an image") : null,

            'mimes' => $ruleParam !== null && !$this->validateMimes($value, $ruleParam) ?
                ($messages["{$field}.mimes"] ?? "{$field} must be a file of type: {$ruleParam}") : null,

            'max_size' => $ruleParam !== null && !$this->validateFileSize($value, (int)$ruleParam) ?
                ($messages["{$field}.max_size"] ?? "{$field} must not exceed {$ruleParam}KB") : null,

            // IP Address
            'ip' => !filter_var($value, FILTER_VALIDATE_IP) ?
                ($messages["{$field}.ip"] ?? "{$field} must be a valid IP address") : null,

            'ipv4' => !filter_var($value, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) ?
                ($messages["{$field}.ipv4"] ?? "{$field} must be a valid IPv4 address") : null,

            'ipv6' => !filter_var($value, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) ?
                ($messages["{$field}.ipv6"] ?? "{$field} must be a valid IPv6 address") : null,

            // JSON
            'json' => !$this->isValidJson($value) ?
                ($messages["{$field}.json"] ?? "{$field} must be valid JSON") : null,

            default => null
        };
    }

    private function validateDateFormat(mixed $value, string $format): bool
    {
        $date = \DateTime::createFromFormat($format, (string)$value);
        return $date && $date->format($format) === $value;
    }

    private function validateImage(mixed $file): bool
    {
        if (!is_array($file) || !isset($file['tmp_name'])) return false;
        $imageInfo = @getimagesize($file['tmp_name']);
        return $imageInfo !== false;
    }

    private function validateMimes(mixed $file, string $mimes): bool
    {
        if (!is_array($file) || !isset($file['tmp_name'])) return false;
        $allowedMimes = explode(',', $mimes);
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $fileMime = finfo_file($finfo, $file['tmp_name']);
        finfo_close($finfo);
        return in_array($fileMime, $allowedMimes, true);
    }

    private function validateFileSize(mixed $file, int $maxSizeKB): bool
    {
        if (!is_array($file) || !isset($file['size'])) return false;
        return ($file['size'] / 1024) <= $maxSizeKB;
    }

    private function isValidJson(mixed $value): bool
    {
        if (!is_string($value)) return false;
        json_decode($value);
        return json_last_error() === JSON_ERROR_NONE;
    }

    // ==================
    // UTILITIES
    // ==================

    private function getAllServerHeaders(): array
    {
        $headers = [];

        foreach ($_SERVER as $key => $value) {
            if (str_starts_with($key, 'HTTP_')) {
                $key = substr($key, 5);
            } elseif (!in_array($key, self::SERVER_KEYS, true)) {
                continue;
            }
            $headerName = str_replace(' ', '-', ucwords(strtolower(str_replace(['_', '-'], ' ', $key))));
            $headers[$headerName] = $value;
        }

        if (function_exists('apache_request_headers')) {
            $headers = array_merge($headers, apache_request_headers() ?: []);
        }

        if (function_exists('getallheaders')) {
            $headers = array_merge($headers, getallheaders() ?: []);
        }

        return $headers;
    }

    private function getAllRequestParams(): array
    {
        $params = $_REQUEST;
        unset($params['it']); // Remove ProcessWire URL segment param
        return $params;
    }

    private function sanitize(string $filter, mixed $value): mixed
    {
        return $this->wire->sanitizer->$filter($value);
    }

    public function __call(string $name, array $_arguments): mixed
    {
        return $this->input($name);
    }

    public function __get(string $name): mixed
    {
        return $this->input($name);
    }
}
