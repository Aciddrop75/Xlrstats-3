<?php
declare(strict_types=1);

namespace App\Service;

use InvalidArgumentException;

/**
 * Small reader for MaxMind DB (.mmdb) files: GeoLite2, GeoIP2 and DB-IP databases.
 *
 * Pure PHP, no extension and no Composer package needed. The file is read in small blocks, never loaded as a whole
 * (a city database is more than 100 MB). Format: https://maxmind.github.io/MaxMind-DB/
 */
class MmdbReader
{
    private const METADATA_MARKER = "\xAB\xCD\xEFMaxMind.com";
    private const MAX_METADATA = 131072;
    private const BLOCK = 8192;
    private const MAX_BLOCKS = 96;

    /**
     * @var resource|null
     */
    private $handle;

    private int $size;

    /**
     * @var array<string, mixed>
     */
    private array $metadata;

    private int $nodeCount;

    private int $recordSize;

    private int $nodeBytes;

    private int $searchTreeSize;

    private int $ipVersion;

    private ?int $ipv4Start = null;

    /**
     * @var array<int, string>
     */
    private array $blocks = [];

    /**
     * @var array<string, array<string, mixed>|null>
     */
    private array $found = [];

    /**
     * @param string $file Path of the .mmdb file
     * @throws \InvalidArgumentException When the file is missing or not a MaxMind DB
     */
    public function __construct(string $file)
    {
        $handle = is_file($file) ? @fopen($file, 'rb') : false;
        if ($handle === false) {
            throw new InvalidArgumentException('Cannot open ' . basename($file));
        }
        $this->handle = $handle;
        $this->size = (int)filesize($file);
        $this->metadata = $this->readMetadata();
        $this->nodeCount = (int)($this->metadata['node_count'] ?? 0);
        $this->recordSize = (int)($this->metadata['record_size'] ?? 0);
        $this->ipVersion = (int)($this->metadata['ip_version'] ?? 0);
        if ($this->nodeCount < 1 || !in_array($this->recordSize, [24, 28, 32], true) || !in_array($this->ipVersion, [4, 6], true)) {
            throw new InvalidArgumentException('Not a valid MaxMind DB file');
        }
        $this->nodeBytes = intdiv($this->recordSize, 4);
        $this->searchTreeSize = $this->nodeCount * $this->nodeBytes;
        if ($this->searchTreeSize + 16 > $this->size) {
            throw new InvalidArgumentException('The MaxMind DB file is incomplete');
        }
    }

    /**
     * @return void
     */
    public function __destruct()
    {
        $this->close();
    }

    /**
     * @return void
     */
    public function close(): void
    {
        if (is_resource($this->handle)) {
            fclose($this->handle);
        }
        $this->handle = null;
    }

    /**
     * @return array<string, mixed> The metadata section (database_type, build_epoch, node_count, ...)
     */
    public function metadata(): array
    {
        return $this->metadata;
    }

    /**
     * Record of an IP address.
     *
     * @param string $address IPv4 or IPv6 address
     * @return array<string, mixed>|null The data record, null when the address is not in the database
     */
    public function get(string $address): ?array
    {
        if (array_key_exists($address, $this->found)) {
            return $this->found[$address];
        }
        $packed = @inet_pton($address);
        if ($packed === false) {
            return $this->found[$address] = null;
        }
        $isV4 = strlen($packed) === 4;
        if ($isV4 === false && $this->ipVersion === 4) {
            return $this->found[$address] = null;
        }
        if (count($this->found) > 2000) {
            $this->found = [];
        }
        $record = $this->lookup($packed, $isV4);

        return $this->found[$address] = $record;
    }

    /**
     * @param string $packed Packed address (4 or 16 bytes)
     * @param bool $isV4 Whether the address is IPv4
     * @return array<string, mixed>|null
     */
    private function lookup(string $packed, bool $isV4): ?array
    {
        $bits = strlen($packed) * 8;
        $node = 0;
        $start = 0;
        if ($isV4 && $this->ipVersion === 6) {
            $node = $this->ipv4StartNode();
            $start = 0;
        }
        for ($i = $start; $i < $bits && $node < $this->nodeCount; $i++) {
            $bit = (ord($packed[$i >> 3]) >> (7 - ($i & 7))) & 1;
            $node = $this->readNode($node, $bit);
        }
        if ($node === $this->nodeCount) {
            return null;
        }
        if ($node < $this->nodeCount) {
            throw new InvalidArgumentException('Invalid search tree');
        }
        $offset = $this->searchTreeSize + ($node - $this->nodeCount);
        $value = $this->decode($offset, $this->searchTreeSize + 16, $offset);

        return is_array($value) ? $value : null;
    }

    /**
     * IPv4 addresses live in the IPv4-mapped part of an IPv6 tree: 96 zero bits first.
     *
     * @return int
     */
    private function ipv4StartNode(): int
    {
        if ($this->ipv4Start !== null) {
            return $this->ipv4Start;
        }
        $node = 0;
        for ($i = 0; $i < 96 && $node < $this->nodeCount; $i++) {
            $node = $this->readNode($node, 0);
        }

        return $this->ipv4Start = $node;
    }

    /**
     * @param int $node Node number
     * @param int $bit 0 = left record, 1 = right record
     * @return int Record value
     */
    private function readNode(int $node, int $bit): int
    {
        $raw = $this->bytes($node * $this->nodeBytes, $this->nodeBytes);
        $b = array_values(unpack('C*', $raw));
        switch ($this->recordSize) {
            case 24:
                $o = $bit * 3;

                return ($b[$o] << 16) | ($b[$o + 1] << 8) | $b[$o + 2];
            case 28:
                if ($bit === 0) {
                    return (($b[3] & 0xF0) << 20) | ($b[0] << 16) | ($b[1] << 8) | $b[2];
                }

                return (($b[3] & 0x0F) << 24) | ($b[4] << 16) | ($b[5] << 8) | $b[6];
            default:
                $o = $bit * 4;

                return ($b[$o] << 24) | ($b[$o + 1] << 16) | ($b[$o + 2] << 8) | $b[$o + 3];
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function readMetadata(): array
    {
        $length = min($this->size, self::MAX_METADATA);
        $tail = $this->raw($this->size - $length, $length);
        $position = strrpos($tail, self::METADATA_MARKER);
        if ($position === false) {
            throw new InvalidArgumentException('Not a MaxMind DB file (no metadata)');
        }
        $start = $this->size - $length + $position + strlen(self::METADATA_MARKER);
        $metadata = $this->decode($start, $start, $start);
        if (!is_array($metadata)) {
            throw new InvalidArgumentException('Invalid metadata');
        }

        return $metadata;
    }

    /**
     * Read bytes from the file through a small block cache.
     *
     * @param int $offset Absolute offset
     * @param int $length Number of bytes
     * @return string
     */
    private function bytes(int $offset, int $length): string
    {
        if ($length <= 0) {
            return '';
        }
        if ($offset < 0 || $offset + $length > $this->size) {
            throw new InvalidArgumentException('Read outside the MaxMind DB file');
        }
        $first = intdiv($offset, self::BLOCK);
        $last = intdiv($offset + $length - 1, self::BLOCK);
        $out = '';
        for ($i = $first; $i <= $last; $i++) {
            if (!isset($this->blocks[$i])) {
                if (count($this->blocks) >= self::MAX_BLOCKS) {
                    $this->blocks = [];
                }
                $this->blocks[$i] = $this->raw($i * self::BLOCK, self::BLOCK);
            }
            $block = $this->blocks[$i];
            $from = $i === $first ? $offset - $i * self::BLOCK : 0;
            $to = $i === $last ? ($offset + $length) - $i * self::BLOCK : self::BLOCK;
            $out .= substr($block, $from, $to - $from);
        }
        if (strlen($out) !== $length) {
            throw new InvalidArgumentException('Short read in the MaxMind DB file');
        }

        return $out;
    }

    /**
     * @param int $offset Absolute offset
     * @param int $length Number of bytes
     * @return string
     */
    private function raw(int $offset, int $length): string
    {
        if (!is_resource($this->handle)) {
            throw new InvalidArgumentException('The MaxMind DB file is closed');
        }
        fseek($this->handle, $offset);
        $data = fread($this->handle, $length);

        return $data === false ? '' : $data;
    }

    /**
     * Decode one value of the data section.
     *
     * @param int $offset Absolute offset of the value
     * @param int $base Absolute offset where pointers are counted from (start of the data section)
     * @param int $next Receives the offset after the value
     * @return mixed
     */
    private function decode(int $offset, int $base, int &$next)
    {
        $ctrl = ord($this->bytes($offset, 1));
        $offset++;
        $type = $ctrl >> 5;

        if ($type === 1) {
            $ss = ($ctrl >> 3) & 3;
            $vvv = $ctrl & 7;
            $raw = $ss === 3 ? $this->bytes($offset, 4) : $this->bytes($offset, $ss + 1);
            $offset += $ss === 3 ? 4 : $ss + 1;
            $n = 0;
            foreach (array_values(unpack('C*', $raw)) as $byte) {
                $n = ($n << 8) | $byte;
            }
            switch ($ss) {
                case 0:
                    $pointer = ($vvv << 8) | $n;
                    break;
                case 1:
                    $pointer = (($vvv << 16) | $n) + 2048;
                    break;
                case 2:
                    $pointer = (($vvv << 24) | $n) + 526336;
                    break;
                default:
                    $pointer = $n;
            }
            $ignored = 0;
            $value = $this->decode($base + $pointer, $base, $ignored);
            $next = $offset;

            return $value;
        }

        if ($type === 0) {
            $type = 7 + ord($this->bytes($offset, 1));
            $offset++;
        }

        $size = $ctrl & 31;
        if ($size === 29) {
            $size = 29 + ord($this->bytes($offset, 1));
            $offset += 1;
        } elseif ($size === 30) {
            $raw = unpack('n', $this->bytes($offset, 2));
            $size = 285 + $raw[1];
            $offset += 2;
        } elseif ($size === 31) {
            $raw = unpack('C3', $this->bytes($offset, 3));
            $size = 65821 + (($raw[1] << 16) | ($raw[2] << 8) | $raw[3]);
            $offset += 3;
        }

        switch ($type) {
            case 7: // map
                $map = [];
                for ($i = 0; $i < $size; $i++) {
                    $key = $this->decode($offset, $base, $offset);
                    $map[(string)$key] = $this->decode($offset, $base, $offset);
                }
                $next = $offset;

                return $map;
            case 11: // array
                $list = [];
                for ($i = 0; $i < $size; $i++) {
                    $list[] = $this->decode($offset, $base, $offset);
                }
                $next = $offset;

                return $list;
            case 14: // boolean: the size is the value
                $next = $offset;

                return $size === 1;
            case 2: // utf-8 string
            case 4: // bytes
                $next = $offset + $size;

                return $this->bytes($offset, $size);
            case 3: // double
                $next = $offset + 8;

                return unpack('E', $this->bytes($offset, 8))[1];
            case 15: // float
                $next = $offset + 4;

                return unpack('G', $this->bytes($offset, 4))[1];
            case 5: // uint16
            case 6: // uint32
            case 8: // int32
            case 9: // uint64
            case 10: // uint128
                $next = $offset + $size;
                if ($size === 0) {
                    return 0;
                }
                $raw = $this->bytes($offset, $size);
                if ($type === 10 || $size > 7) {
                    return bin2hex($raw);
                }
                $n = 0;
                foreach (array_values(unpack('C*', $raw)) as $byte) {
                    $n = ($n << 8) | $byte;
                }
                if ($type === 8 && $size === 4 && $n >= 0x80000000) {
                    $n -= 0x100000000;
                }

                return $n;
            default: // 12 data cache container, 13 end marker: nothing useful
                $next = $offset + $size;

                return null;
        }
    }
}
