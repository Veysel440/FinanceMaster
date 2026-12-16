<?php

namespace Tests\Unit;

use App\Services\Import\Xlsx\XmlStreamWrapper;
use PHPUnit\Framework\TestCase;
use XMLReader;

class XmlStreamWrapperTest extends TestCase
{
    /** @return resource */
    private function stream(string $content)
    {
        $stream = fopen('php://memory', 'w+b');
        fwrite($stream, $content);
        rewind($stream);

        return $stream;
    }

    public function test_reader_gets_the_registered_stream_and_leaves_it_open(): void
    {
        $stream = $this->stream('<a><b>Ğüş</b></a>');
        $x = new XMLReader;
        $this->assertTrue($x->open(XmlStreamWrapper::register($stream), 'UTF-8', LIBXML_NONET));
        $this->assertTrue($x->read());
        $this->assertSame('Ğüş', $x->readString());
        $x->close();

        // Akışı açan kapatır.
        $this->assertIsResource($stream);
        fclose($stream);
    }

    public function test_two_open_readers_do_not_mix(): void
    {
        $one = new XMLReader;
        $two = new XMLReader;
        $one->open(XmlStreamWrapper::register($this->stream('<bir/>')));
        $two->open(XmlStreamWrapper::register($this->stream('<iki/>')));
        $two->read();
        $one->read();

        $this->assertSame(['bir', 'iki'], [$one->name, $two->name]);
    }

    public function test_address_works_once_and_cannot_be_guessed(): void
    {
        $uri = XmlStreamWrapper::register($this->stream('<a/>'));
        $this->assertNotSame($uri, XmlStreamWrapper::register($this->stream('<b/>')));
        $this->assertSame('<a/>', file_get_contents($uri));
        $this->assertFalse(@file_get_contents($uri));
        $this->assertFalse(file_exists($uri));

        [$scheme] = explode('://', $uri);
        $this->assertFalse(@file_get_contents($scheme.'://'.str_repeat('0', 32)));
    }

    public function test_address_is_read_only_and_can_be_forgotten(): void
    {
        $uri = XmlStreamWrapper::register($this->stream('<a/>'));
        $this->assertFalse(@fopen($uri, 'w'));
        $this->assertFalse(@fopen($uri, 'r+'));
        $this->assertTrue(file_exists($uri));
        XmlStreamWrapper::forget($uri);
        $this->assertFalse(@fopen($uri, 'r'));
    }
}
