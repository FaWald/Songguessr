<?php

declare(strict_types=1);

final class ClipInspector
{
    /**
     * @return array{path: string, mime: string}
     * @throws UnexpectedValueException With a reason for the operator, never for the players.
     */
    public static function inspect(string $directory, string $clipFile): array
    {
        if (!preg_match('/\A[A-Za-z0-9][A-Za-z0-9._-]{0,254}\z/', $clipFile) || str_ends_with($clipFile, '.')) {
            throw new UnexpectedValueException('Ungültiger Dateiname.');
        }
        $root = @realpath($directory);
        if ($root === false || !is_dir($root)) {
            throw new UnexpectedValueException('Clip-Verzeichnis nicht lesbar.');
        }
        $prefix = rtrim($root, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
        $path = @realpath($prefix . $clipFile);
        if ($path === false) {
            throw new UnexpectedValueException('Datei fehlt oder ist nicht lesbar.');
        }
        $inside = DIRECTORY_SEPARATOR === '\\'
            ? strncasecmp($path, $prefix, strlen($prefix)) === 0
            : str_starts_with($path, $prefix);
        if (!$inside) {
            throw new UnexpectedValueException('Datei liegt außerhalb des Clip-Verzeichnisses.');
        }
        $file = is_file($path) && is_readable($path) ? @fopen($path, 'rb') : false;
        if ($file === false) {
            throw new UnexpectedValueException('Datei nicht lesbar.');
        }
        try {
            return ['path' => $path, 'mime' => self::mime($file)];
        } finally {
            fclose($file);
        }
    }

    /** @param resource $file */
    private static function mime($file): string
    {
        $size = fstat($file)['size'] ?? 0;
        $header = self::read($file, 0, 12);
        if (str_starts_with($header, 'RIFF') && substr($header, 8, 4) === 'WAVE') {
            self::wave($file, $header, $size);
            return 'audio/wav';
        }
        self::mp3($file, $size);
        return 'audio/mpeg';
    }

    private static function read($file, int $offset, int $length): string
    {
        $data = fseek($file, $offset) === 0 ? fread($file, $length) : false;
        if ($data === false || strlen($data) !== $length) {
            throw new UnexpectedValueException('Audiodatei nicht lesbar oder abgeschnitten.');
        }
        return $data;
    }

    // RIFF pads odd-length chunks to the next even byte, including nested LIST entries.
    private static function chunks($file, int $offset, int $end): Generator
    {
        while ($offset < $end) {
            $chunk = self::read($file, $offset, 8);
            $length = unpack('V', $chunk, 4)[1];
            $offset += 8;
            $next = $offset + $length + ($length & 1);
            if ($next > $end) {
                throw new UnexpectedValueException('WAV-Block abgeschnitten.');
            }
            yield [substr($chunk, 0, 4), $offset, $length];
            $offset = $next;
        }
    }

    private static function wave($file, string $header, int $size): void
    {
        if (unpack('V', $header, 4)[1] + 8 !== $size) {
            throw new UnexpectedValueException('Ungültige WAV-Dateigröße.');
        }
        $frameSize = $dataSize = 0;
        foreach (self::chunks($file, 12, $size) as [$id, $offset, $length]) {
            if ($id === 'fmt ') {
                if ($length < 16) {
                    throw new UnexpectedValueException('WAV-Formatblock abgeschnitten.');
                }
                $format = self::read($file, $offset, min($length, 40));
                $fmt = unpack('vtype/vchannels/Vrate/Vthroughput/vframe/vbits', $format);
                if ($fmt['type'] === 0xfffe && strlen($format) === 40
                    && substr($format, 26, 14) === "\0\0\0\0\x10\0\x80\0\0\xaa\0\x38\x9b\x71") {
                    $fmt['type'] = unpack('v', $format, 24)[1];
                }
                $bits = match ($fmt['type']) {
                    1 => [8, 16, 24, 32],
                    3 => [32, 64],
                    default => [],
                };
                if ($fmt['channels'] < 1 || $fmt['rate'] < 1 || !in_array($fmt['bits'], $bits, true)
                    || $fmt['frame'] !== $fmt['channels'] * intdiv($fmt['bits'], 8)
                    || $fmt['throughput'] !== $fmt['rate'] * $fmt['frame']) {
                    throw new UnexpectedValueException('Ungültiges PCM-WAV-Format.');
                }
                $frameSize = $fmt['frame'];
            } elseif ($id === 'data') {
                $dataSize = $length;
            } elseif (strtoupper($id) === 'ID3 ') {
                self::id3($file, $offset, $offset + $length);
            } elseif ($id === 'LIST' && $length >= 4 && self::read($file, $offset, 4) === 'INFO') {
                foreach (self::chunks($file, $offset + 4, $offset + $length) as [$field]) {
                    self::checkField($field);
                }
            } else {
                self::checkField($id);
            }
        }
        if ($frameSize === 0 || $dataSize === 0 || $dataSize % $frameSize !== 0) {
            throw new UnexpectedValueException('WAV-Audiodaten fehlen oder sind abgeschnitten.');
        }
    }

    private static function checkField(string $field): void
    {
        $detail = match ($field) {
            'INAM', 'TT2', 'TT3', 'TIT2', 'TIT3', 'TSOT', 'TITLE' => 'Titel',
            'IART', 'TP1', 'TP2', 'TP3', 'TP4', 'TOA', 'TPE1', 'TPE2', 'TPE3', 'TPE4', 'TOPE', 'TSOP',
            'ARTIST', 'ALBUM ARTIST', 'ALBUMARTIST' => 'Interpret',
            'PIC', 'APIC', 'COVER ART' => 'Cover',
            'DISP' => 'Anzeigetext oder Bild',
            default => null,
        };
        if ($detail !== null) {
            throw new UnexpectedValueException("Metadaten enthalten $detail ($field).");
        }
    }

    private static function synchsafe(string $bytes): int
    {
        $size = 0;
        for ($i = 0; $i < 4; $i++) {
            $byte = ord($bytes[$i]);
            if ($byte > 127) {
                throw new UnexpectedValueException('Ungültige ID3-Größenangabe.');
            }
            $size = ($size << 7) | $byte;
        }
        return $size;
    }

    // Walk frame headers only. Neither artwork nor arbitrary strings in the encoder field need to be read.
    private static function id3($file, int $offset, int $limit): int
    {
        $header = self::read($file, $offset, 10);
        $version = ord($header[3]);
        $flags = ord($header[5]);
        if (!str_starts_with($header, 'ID3') || $version < 2 || $version > 4) {
            throw new UnexpectedValueException('Unbekanntes ID3-Format.');
        }
        $offset += 10;
        $end = $offset + self::synchsafe(substr($header, 6));
        $next = $end + ($version === 4 && ($flags & 0x10) ? 10 : 0);
        if ($next > $limit) {
            throw new UnexpectedValueException('ID3-Daten abgeschnitten.');
        }
        if ($flags & 0x40) {
            // ID3v2.3 excludes the four length bytes; v2.4 includes them.
            $bytes = self::read($file, $offset, 4);
            $length = match ($version) {
                3 => 4 + unpack('N', $bytes)[1],
                4 => self::synchsafe($bytes),
                2 => throw new UnexpectedValueException('Komprimierte ID3v2.2-Daten sind nicht prüfbar.'),
            };
            $offset += $length;
            if ($length < ($version === 3 ? 10 : 6) || $offset > $end) {
                throw new UnexpectedValueException('Ungültiger erweiterter ID3-Header.');
            }
        }
        $headerSize = $version === 2 ? 6 : 10;
        while ($offset < $end) {
            $frame = self::read($file, $offset, min($headerSize, $end - $offset));
            if ($frame[0] === "\0") {
                while ($offset < $end) {
                    $length = min(8192, $end - $offset);
                    if (trim(self::read($file, $offset, $length), "\0") !== '') {
                        throw new UnexpectedValueException('Ungültige ID3-Füllbytes.');
                    }
                    $offset += $length;
                }
                break;
            }
            $field = substr($frame, 0, $version === 2 ? 3 : 4);
            if (strlen($frame) !== $headerSize || !preg_match('/\A[A-Z0-9]+\z/', $field)) {
                throw new UnexpectedValueException('Ungültiger ID3-Block.');
            }
            $length = match ($version) {
                2 => unpack('N', "\0" . substr($frame, 3))[1],
                3 => unpack('N', $frame, 4)[1],
                4 => self::synchsafe(substr($frame, 4, 4)),
            };
            $offset += $headerSize + $length;
            if ($length === 0 || $offset > $end) {
                throw new UnexpectedValueException('ID3-Block leer oder abgeschnitten.');
            }
            self::checkField($field);
        }
        return $next;
    }

    private static function mp3($file, int $size): void
    {
        $offset = 0;
        $hasAudio = false;
        while ($offset < $size) {
            $header = self::read($file, $offset, 4);
            if (str_starts_with($header, 'ID3')) {
                $offset = self::id3($file, $offset, $size);
                continue;
            }
            if ($hasAudio && $header[0] !== "\xff") {
                self::mp3Tail($file, $offset, $size);
                return;
            }
            $offset += self::mp3FrameSize($header);
            $hasAudio = true;
        }
        if (!$hasAudio || $offset > $size) {
            throw new UnexpectedValueException('MP3-Audiodaten fehlen oder sind abgeschnitten.');
        }
    }

    // APEv2 (often just ReplayGain) may precede the fixed-length ID3v1 tag.
    private static function mp3Tail($file, int $offset, int $end): void
    {
        if ($end - $offset >= 128 && self::read($file, $end - 128, 3) === 'TAG') {
            $end -= 128;
            if (trim(self::read($file, $end + 3, 60)) !== '') {
                throw new UnexpectedValueException('ID3v1 enthält Titel oder Interpret.');
            }
            if ($offset === $end) {
                return;
            }
        }
        if ($end - $offset < 32 || self::read($file, $end - 32, 8) !== 'APETAGEX') {
            throw new UnexpectedValueException('Ungültiges MP3-Dateiende.');
        }
        $tag = unpack('Vversion/Vsize/Vcount', self::read($file, $end - 24, 12));
        if ($end - $offset === $tag['size'] + 32 && self::read($file, $offset, 8) === 'APETAGEX') {
            $offset += 32; // Optional APE header is excluded from the size.
        }
        if ($tag['version'] !== 2000 || $tag['size'] !== $end - $offset) {
            throw new UnexpectedValueException('Ungültiges APEv2-Format.');
        }
        $end -= 32;
        for ($i = 0; $i < $tag['count']; $i++) {
            if ($end - $offset < 11) {
                throw new UnexpectedValueException('APEv2-Daten abgeschnitten.');
            }
            $item = self::read($file, $offset, min(8 + 255 + 1, $end - $offset));
            $zero = strpos($item, "\0", 8);
            if ($zero === false || $zero < 10) {
                throw new UnexpectedValueException('Ungültiges APEv2-Feld.');
            }
            $key = strtoupper(substr($item, 8, $zero - 8));
            self::checkField(str_starts_with($key, 'COVER ART') ? 'COVER ART' : $key);
            $offset += $zero + 1 + unpack('V', $item)[1];
        }
        if ($offset !== $end) {
            throw new UnexpectedValueException('Ungültige APEv2-Größenangabe.');
        }
    }

    private static function mp3FrameSize(string $header): int
    {
        $version = (ord($header[1]) >> 3) & 3;
        $layer = (ord($header[1]) >> 1) & 3;
        $bitrate = ord($header[2]) >> 4;
        $rate = (ord($header[2]) >> 2) & 3;
        if (ord($header[0]) !== 0xff || (ord($header[1]) & 0xe0) !== 0xe0
            || $version === 1 || $layer !== 1 || $bitrate === 0 || $bitrate === 15 || $rate === 3) {
            throw new UnexpectedValueException('Ungültiger MP3-Frame.');
        }
        $rates = [44100, 48000, 32000];
        $sampleRate = intdiv($rates[$rate], [4, 0, 2, 1][$version]);
        $bitrates = $version === 3
            ? [0, 32, 40, 48, 56, 64, 80, 96, 112, 128, 160, 192, 224, 256, 320]
            : [0, 8, 16, 24, 32, 40, 48, 56, 64, 80, 96, 112, 128, 144, 160];
        return intdiv(($version === 3 ? 144000 : 72000) * $bitrates[$bitrate], $sampleRate)
            + ((ord($header[2]) >> 1) & 1);
    }
}
