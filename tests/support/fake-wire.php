<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/** Starts fake-provider.php on a free port, hands it its answers and reads back what it was asked. */
final class FakeWire
{
    private static ?string $base = null;
    private static string $dir = '';
    /** @var resource|null */
    private static $process = null;

    /** The address of a running fake provider, started on first use. */
    public static function base(): string
    {
        if (self::$base !== null) {
            return self::$base;
        }

        $probe = stream_socket_server('tcp://127.0.0.1:0');
        ok($probe !== false, 'a free port for the fake provider');
        $name = (string)stream_socket_get_name($probe, false);
        fclose($probe);

        self::$dir = sys_get_temp_dir() . '/cf-fake-' . getmypid() . '-' . bin2hex(random_bytes(3));
        mkdir(self::$dir, 0770, true);

        $null = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
        self::$process = proc_open(
            [PHP_BINARY, '-S', $name, __DIR__ . '/fake-provider.php'],
            [0 => ['file', $null, 'r'], 1 => ['file', $null, 'w'], 2 => ['file', $null, 'w']],
            $pipes,
            null,
            array_merge(getenv(), ['FAKE_PROVIDER_DIR' => self::$dir]),
        );
        ok(is_resource(self::$process), 'the fake provider started');

        register_shutdown_function(static function (): void {
            if (is_resource(self::$process)) {
                proc_terminate(self::$process);
            }
            array_map(static fn(string $f): bool => @unlink($f), glob(self::$dir . '/*') ?: []);
            @rmdir(self::$dir);
        });

        [$host, $port] = explode(':', $name);
        for ($i = 0; $i < 100; $i++) {
            $socket = @fsockopen($host, (int)$port, $errno, $error, 0.2);
            if ($socket !== false) {
                fclose($socket);
                return self::$base = 'http://' . $name;
            }
            usleep(50000);
        }
        throw new RuntimeException('The fake provider never answered on ' . $name);
    }

    /**
     * @param array<int,array<string,mixed>> $replies
     * @param array<int,array<string,mixed>> $models
     */
    public static function script(array $replies, array $models = []): void
    {
        self::base();
        array_map(static fn(string $f): bool => unlink($f), glob(self::$dir . '/request-*.json') ?: []);
        file_put_contents(self::$dir . '/script.json', (string)json_encode($replies));
        file_put_contents(self::$dir . '/models.json', (string)json_encode(['data' => $models, 'has_more' => false]));
    }

    /** @return array<int,array{path:string,headers:array<string,string>,raw:string,body:array<string,mixed>}> */
    public static function requests(): array
    {
        $files = glob(self::$dir . '/request-*.json') ?: [];
        sort($files);
        return array_map(static function (string $file): array {
            $row = json_decode((string)file_get_contents($file), true);
            $row['body'] = json_decode((string)$row['raw'], true);
            return $row;
        }, $files);
    }
}
