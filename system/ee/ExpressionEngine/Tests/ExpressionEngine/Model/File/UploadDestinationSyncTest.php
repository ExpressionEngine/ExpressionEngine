<?php
/**
 * This source file is part of the open source project
 * ExpressionEngine (https://expressionengine.com)
 *
 * @link      https://expressionengine.com/
 * @copyright Copyright (c) 2003-2026, Packet Tide, LLC (https://www.packettide.com)
 * @license   https://expressionengine.com/license Licensed under Apache License, Version 2.0
 */

namespace ExpressionEngine\Tests\Model\File;

use ExpressionEngine\Library\Filesystem\Filesystem;
use ExpressionEngine\Model\File\UploadDestination;
use Mockery as m;
use PHPUnit\Framework\TestCase;

require_once SYSPATH . 'ee/ExpressionEngine/Boot/boot.common.php';

class UploadDestinationSyncTest extends TestCase
{
    use \Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;

    protected function tearDown(): void
    {
        ee()->resetMocks();
        parent::tearDown();
    }

    public function testSyncListsParentsBeforeChildrenAndPreservesRepeatedFileNames()
    {
        $listings = [
            '/' => ['cover.jpg', 'empty', 'photos', '_thumbs', 'index.html'],
            'empty' => [],
            'photos' => ['photos/2026', 'photos/cover.jpg'],
            'photos/2026' => ['photos/2026/cover.jpg'],
            '_thumbs' => ['_thumbs/cover.jpg']
        ];
        $filesystem = $this->createMock(Filesystem::class);
        $filesystem->method('isReadable')->willReturn(true);
        $filesystem->method('isDir')->willReturnCallback(function ($path) use ($listings) {
            return isset($listings[$path]);
        });
        $filesystem->method('getDirectoryContents')->willReturnCallback(function ($path) use ($listings) {
            return $listings[$path];
        });
        $filesystem->expects($this->never())->method('getWithMetadata');

        $destination = $this->destination($filesystem, 'y');
        $this->assertSame([
            '/cover.jpg',
            '/empty',
            '/photos',
            '/photos/2026',
            '/photos/2026/cover.jpg',
            '/photos/cover.jpg'
        ], $destination->getAllFileNames());

        $this->assertSame([
            'photos/2026' => ['photos/2026/cover.jpg' => 'cover.jpg'],
            'photos/cover.jpg' => 'cover.jpg'
        ], $destination->getDirectoryMap('photos', true));
    }

    /** @dataProvider rootOnlySettings */
    public function testSyncSkipsFoldersWithoutReadingTheirContents($stored, $compatibility, $override)
    {
        $filesystem = $this->createMock(Filesystem::class);
        $filesystem->method('isReadable')->willReturn(true);
        $filesystem->expects($this->once())->method('getDirectoryContents')->with('/')
            ->willReturn(['cover.jpg', 'photos']);
        $filesystem->method('isDir')->willReturnMap([['cover.jpg', false], ['photos', true]]);
        $filesystem->expects($this->never())->method('getWithMetadata');

        $destination = $this->destination($filesystem, $stored, $compatibility, $override);
        $this->assertSame(['/cover.jpg'], $destination->getAllFileNames());
    }

    /** @dataProvider rootOnlySettings */
    public function testSyncSkipsPreviouslyQueuedFoldersAndNestedFiles($stored, $compatibility, $override)
    {
        $filesystem = $this->createMock(Filesystem::class);
        $filesystem->expects($this->never())->method('getDirectoryContents');
        $filesystem->expects($this->once())->method('getWithMetadata')->with('/photos')
            ->willReturn(['type' => 'dir', 'path' => 'photos']);
        $filesystem->expects($this->never())->method('getMimetype');

        $destination = $this->destination($filesystem, $stored, $compatibility, $override);
        $this->assertTrue($destination->syncFiles(['/photos', '/photos/cover.jpg']));
    }

    public function rootOnlySettings()
    {
        return [
            'subfolders disabled' => ['n', 'n', null],
            'compatibility mode' => ['y', 'y', null],
            'subfolders disabled in config' => ['y', 'n', 'n']
        ];
    }

    private function destination(Filesystem $filesystem, $stored, $compatibility = 'n', $override = null)
    {
        $settings = [
            'file_manager_compatibility_mode' => $compatibility,
            'upload_preferences' => $override === null ? [] : [7 => ['allow_subfolders' => $override]]
        ];
        $config = m::mock();
        $config->shouldReceive('item')->andReturnUsing(function ($key) use ($settings) {
            return $settings[$key] ?? false;
        });
        $config->shouldReceive('loadFile')->with('mimes')->andReturn([]);
        ee()->setMock('config', $config);

        $destination = $this->getMockBuilder(UploadDestination::class)->onlyMethods(['getFilesystem'])->getMock();
        $destination->method('getFilesystem')->willReturn($filesystem);
        $destination->setRawProperty('id', 7);
        $destination->setRawProperty('allow_subfolders', $stored);
        $destination->setProperty('allowed_types', ['all']);

        return $destination;
    }
}
