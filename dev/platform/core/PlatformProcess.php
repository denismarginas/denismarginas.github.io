<?php

class PlatformProcess
{
    public static function run(array $cmd, string $stdin = '', int $timeout = 60, array $env = [], ?string $cwd = null): array
    {
        $vars = getenv();
        $vars = is_array($vars) ? array_merge($vars, $env) : $env;
        $proc = proc_open($cmd, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $cwd ?? ENGINE_PROJECT_ROOT, $vars, ['bypass_shell' => true]);
        if (!is_resource($proc)) return ['stdout' => '', 'stderr' => 'Could not start ' . $cmd[0], 'code' => -1];
        fwrite($pipes[0], $stdin);
        fclose($pipes[0]);
        stream_set_blocking($pipes[1], false);
        stream_set_blocking($pipes[2], false);
        $out = '';
        $err = '';
        $code = -1;
        $end = time() + $timeout;
        while (true) {
            $out .= (string) stream_get_contents($pipes[1]);
            $err .= (string) stream_get_contents($pipes[2]);
            $status = proc_get_status($proc);
            if (!$status['running']) {
                $code = (int) $status['exitcode'];
                break;
            }
            if (time() > $end) {
                proc_terminate($proc);
                $err .= ' Timed out after ' . $timeout . 's.';
                break;
            }
            usleep(50000);
        }
        $out .= (string) stream_get_contents($pipes[1]);
        $err .= (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        proc_close($proc);
        return ['stdout' => $out, 'stderr' => $err, 'code' => $code];
    }
}
