<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Objeto de respuesta HTTP desacoplado para permitir pruebas unitarias e integración sin exit().
 */
final class Response
{
    /** @var array<string, string> */
    private array $headers;

    public function __construct(
        public readonly int $statusCode,
        public readonly string $body,
        array $headers = []
    ) {
        $this->headers = $headers;
    }

    /** @param array<string, string> $headers */
    public static function html(string $html, int $status = 200, array $headers = []): self
    {
        return new self($status, $html, array_merge([
            'Content-Type' => 'text/html; charset=UTF-8',
        ], $headers));
    }

    /** @param array<string, mixed> $payload */
    public static function json(array $payload, int $status = 200, array $headers = []): self
    {
        $encoded = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        return new self($status, $encoded !== false ? $encoded : '{}', array_merge([
            'Content-Type' => 'application/json; charset=UTF-8',
        ], $headers));
    }

    public static function redirect(string $location, int $status = 302): self
    {
        return new self($status, '', ['Location' => $location]);
    }

    /** @return array<string, string> */
    public function headers(): array
    {
        return $this->headers;
    }

    public function header(string $name): ?string
    {
        return $this->headers[$name] ?? null;
    }

    public function send(): void
    {
        if (!headers_sent()) {
            http_response_code($this->statusCode);
            foreach ($this->headers as $name => $value) {
                header($name . ': ' . $value);
            }
        }

        echo $this->body;
    }

    public static function e(?string $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }

    /** @param array<string, mixed> $data */
    public static function render(string $viewPath, array $data = []): string
    {
        $fullPath = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'Views' . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $viewPath) . '.php';
        if (!is_file($fullPath)) {
            throw new \RuntimeException('Vista no encontrada: ' . $viewPath);
        }

        extract($data, EXTR_SKIP);
        ob_start();
        require $fullPath;
        $output = ob_get_clean();

        return $output !== false ? $output : '';
    }
}
