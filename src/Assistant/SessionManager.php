<?php

declare(strict_types=1);

namespace vocweb\UpgradePilot\Assistant;

use vocweb\UpgradePilot\Assistant\DTOs\UpgradePlan;
use vocweb\UpgradePilot\Assistant\DTOs\UpgradeSession;

class SessionManager
{
    public function __construct(
        private readonly string $sessionDir = '.upgrade-pilot',
    ) {}

    public function create(string $basePath, UpgradePlan $plan): UpgradeSession
    {
        $session = new UpgradeSession(
            id: bin2hex(random_bytes(16)),
            basePath: $basePath,
            plan: $plan,
        );

        $this->save($session);

        return $session;
    }

    public function load(string $basePath): ?UpgradeSession
    {
        $path = $this->sessionPath($basePath);

        if (! file_exists($path)) {
            return null;
        }

        $contents = file_get_contents($path);

        if ($contents === false) {
            return null;
        }

        $data = json_decode($contents, true);

        if (! is_array($data)) {
            return null;
        }

        return UpgradeSession::fromArray($data);
    }

    public function save(UpgradeSession $session): void
    {
        $dir = $this->sessionDirectory($session->basePath);

        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        $path = $this->sessionPath($session->basePath);

        file_put_contents(
            $path,
            json_encode($session->toArray(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
        );
    }

    public function exists(string $basePath): bool
    {
        return file_exists($this->sessionPath($basePath));
    }

    public function delete(string $basePath): void
    {
        $path = $this->sessionPath($basePath);

        if (file_exists($path)) {
            unlink($path);
        }

        $dir = $this->sessionDirectory($basePath);

        if (is_dir($dir) && $this->isDirectoryEmpty($dir)) {
            rmdir($dir);
        }
    }

    private function sessionDirectory(string $basePath): string
    {
        return rtrim($basePath, '/') . '/' . $this->sessionDir;
    }

    private function sessionPath(string $basePath): string
    {
        return $this->sessionDirectory($basePath) . '/session.json';
    }

    private function isDirectoryEmpty(string $dir): bool
    {
        $handle = opendir($dir);

        if ($handle === false) {
            return false;
        }

        while (($entry = readdir($handle)) !== false) {
            if ($entry !== '.' && $entry !== '..') {
                closedir($handle);

                return false;
            }
        }

        closedir($handle);

        return true;
    }
}
