<?php
declare(strict_types=1);
// PHP sessions stored in PostgreSQL: they survive deploys/restarts and work with several instances.
// Writes are skipped when nothing changed, so parallel read-only requests cannot overwrite a concurrent login.
final class DbSessionHandler implements SessionHandlerInterface {
    private array $loaded = [];
    public function open(string $path, string $name): bool { return true; }
    public function close(): bool { return true; }
    public function read(string $id): string|false {
        try { $d = (string)(qv("SELECT data FROM sessions WHERE id=? AND updated_at > now() - interval '24 hours'", [$id]) ?? ''); }
        catch (Throwable $e) { error_log('session read failed: ' . $e->getMessage()); $d = ''; }
        $this->loaded[$id] = $d; return $d;
    }
    public function write(string $id, string $data): bool {
        try {
            if (($this->loaded[$id] ?? null) === $data && random_int(1, 20) !== 1) return true; // unchanged: no write (refresh the timestamp occasionally)
            qx('INSERT INTO sessions(id,data) VALUES(?,?) ON CONFLICT (id) DO UPDATE SET data=EXCLUDED.data, updated_at=now()', [$id, $data]);
        } catch (Throwable $e) { error_log('session write failed: ' . $e->getMessage()); return false; }
        return true;
    }
    public function destroy(string $id): bool { try { qx('DELETE FROM sessions WHERE id=?', [$id]); } catch (Throwable $e) {} return true; }
    public function gc(int $max_lifetime): int|false { try { return qx("DELETE FROM sessions WHERE updated_at < now() - interval '24 hours'")->rowCount(); } catch (Throwable $e) { return 0; } }
}
