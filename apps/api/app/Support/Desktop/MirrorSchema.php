<?php

namespace App\Support\Desktop;

use App\Exceptions\Domain\DesktopExportException;

/** The mirror schema definition shared with the Electron app (apps/desktop/db/mirror-schema.json), read-only. */
final class MirrorSchema
{
    /**
     * @param  array<string, array{mutable: bool, columns: list<array{name: string, type: string, nullable: bool}>, excluded: array<string, string>}>  $tables
     */
    public function __construct(public readonly int $schemaVersion, public readonly array $tables) {}

    /** @throws DesktopExportException */
    public static function load(?string $path = null): self
    {
        $path ??= (string) config('desktop.mirror_schema_path');
        $text = is_file($path) ? file_get_contents($path) : false;
        $data = $text === false ? null : json_decode($text, true);
        if (! is_array($data) || ! is_int($data['schemaVersion'] ?? null) || ! is_array($data['tables'] ?? null)) {
            throw DesktopExportException::schemaUnreadable($path);
        }

        return new self($data['schemaVersion'], $data['tables']);
    }

    /** @return list<string> Parents before children, the order of the file. */
    public function tableNames(): array
    {
        return array_keys($this->tables);
    }

    /** @return list<string> */
    public function columnNames(string $table): array
    {
        return array_map(fn (array $column): string => $column['name'], $this->tables[$table]['columns']);
    }
}
