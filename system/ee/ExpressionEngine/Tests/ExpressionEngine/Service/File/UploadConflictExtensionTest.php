<?php

namespace ExpressionEngine\Tests\Service\File;

use ExpressionEngine\Service\File\Upload;
use PHPUnit\Framework\TestCase;

class UploadConflictExtensionTest extends TestCase
{
    /**
     * Release the service doubles after each conflict operation.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        ee()->resetMocks();
        parent::tearDown();
    }

    /**
     * Resolve a conflict through the service shared by File Manager and the file picker.
     *
     * @dataProvider conflictNames
     * @param string $action Conflict action.
     * @param string $stored Filename assigned during the upload.
     * @param string $original Original name submitted with the form.
     * @param string|null $custom Requested rename.
     * @param string|null $expected Expected resulting name, or null for rejection.
     * @return void
     */
    public function testConflictKeepsTheStoredExtension($action, $stored, $original, $custom, $expected)
    {
        $input = $this->double(['post']);
        $input->method('post')->willReturnMap([
            ['submit', 'save'], ['upload_options', $action], ['original_name', $original], ['rename_custom', $custom]
        ]);
        ee()->setMock('input', $input);
        ee()->setMock('session', $this->double(['getMember']));

        $filesystem = $this->double(['exists', 'copy']);
        $filesystem->method('exists')->willReturn(false);
        $filesystem->expects(($expected !== null && $action === 'replace') ? $this->once() : $this->never())
            ->method('copy')->with('/files/' . $stored, '/files/' . $expected);
        ee()->setMock('Filesystem', $filesystem);

        $file = $this->double(['memberHasAccess', 'save', 'getAbsolutePath']);
        $file->method('memberHasAccess')->willReturn(true);
        $file->file_name = $file->title = $stored;
        $file->site_id = $file->upload_location_id = 1;
        $file->method('getAbsolutePath')->willReturnCallback(function () use ($file) {
            return '/files/' . $file->file_name;
        });
        $file->UploadDestination = $this->double(['getFilesystem']);
        $file->UploadDestination->method('getFilesystem')->willReturn($filesystem);

        $byId = $this->double(['with', 'first']);
        $byId->method('with')->willReturnSelf();
        $byId->method('first')->willReturn($file);
        $byName = $this->double(['filter', 'first']);
        $byName->method('filter')->willReturnSelf();
        $model = $this->double(['get']);
        $model->method('get')->willReturnMap([['File', 7, $byId], ['File', $byName]]);
        ee()->setMock('Model', $model);

        $filemanager = $this->double(['rename_file']);
        $filemanager->expects(($expected !== null && $action === 'rename') ? $this->once() : $this->never())
            ->method('rename_file')->with(7, $expected, $original)->willReturn(['success' => true]);
        ee()->setMock('filemanager', $filemanager);

        $alert = $this->double(['makeInline', 'asIssue', 'withTitle', 'addToBody', 'now']);
        foreach (['makeInline', 'asIssue', 'withTitle', 'addToBody'] as $method) {
            $alert->method($method)->willReturnSelf();
        }
        $alert->expects($expected === null ? $this->once() : $this->never())->method('now');
        ee()->setMock('CP/Alert', $alert);

        $result = (new Upload())->resolveNameConflict(7);
        $this->assertSame($expected !== null, $result['success']);
        if ($expected === null || $action === 'append') {
            $this->assertSame($stored, $file->file_name);
        }
    }

    /**
     * Rename a file through the legacy library that performs the physical copy.
     *
     * @dataProvider physicalNames
     * @param string $stored Filename on disk before resolving the conflict.
     * @param string $requested Filename chosen in the form.
     * @param bool $allowed Whether the move should succeed.
     * @return void
     * @throws \ReflectionException When a legacy library cannot be instantiated.
     */
    public function testPhysicalFileRenamePreservesItsType($stored, $requested, $allowed)
    {
        require_once BASEPATH . 'libraries/Filemanager.php';
        require_once BASEPATH . 'libraries/Upload.php';

        $directory = sys_get_temp_dir() . '/' . uniqid('ee-file-rename-', true) . '/';
        mkdir($directory);
        try {
            file_put_contents($directory . $stored, 'Sample content');
            $manager = (new \ReflectionClass(\Filemanager::class))->newInstanceWithoutConstructor();
            $manager->set_upload_dir_prefs(1, [
                'name' => 'Test', 'server_path' => $directory, 'url' => '',
                'allowed_types' => 'all', 'max_size' => 0, 'max_width' => 0, 'max_height' => 0
            ]);
            $upload = (new \ReflectionClass(\EE_Upload::class))->newInstanceWithoutConstructor();
            $upload->upload_path = $directory;
            ee()->setMock('upload', $upload);
            $security = $this->double(['sanitize_filename']);
            $security->method('sanitize_filename')->willReturnArgument(0);
            ee()->setMock('security', $security);
            ee()->setMock('lang', $this->double(['load', 'line']));

            $result = $manager->_rename_raw_file($stored, $requested, 1);

            if ($allowed) {
                $this->assertSame($directory . $requested, $result);
                $this->assertSame('Sample content', file_get_contents($result));
                $this->assertFileDoesNotExist($directory . $stored);
            } else {
                $this->assertArrayHasKey('error', $result);
                $this->assertSame('Sample content', file_get_contents($directory . $stored));
                $this->assertFileDoesNotExist($directory . $requested);
            }
        } finally {
            foreach ([$stored, $requested] as $name) {
                if (file_exists($directory . $name)) {
                    unlink($directory . $name);
                }
            }
            rmdir($directory);
        }
    }

    /**
     * Cover generated collision names, normal extensions, and attempts to change type.
     *
     * @return array
     */
    public static function physicalNames()
    {
        return [
            'extensionless' => ['README_1', 'OVERVIEW', true],
            'trailing collision dot' => ['README_1.', 'OVERVIEW', true],
            'uppercase extension' => ['photo_1.JPG', 'cover.JPG', true],
            'removed extension' => ['notes_1.txt', 'NOTES', false],
            'added extension' => ['README_1.', 'notes.txt', false]
        ];
    }

    /**
     * Create a double for the portion of a legacy service used by the upload path.
     *
     * @param array $methods Methods exposed by the service.
     * @return \PHPUnit\Framework\MockObject\MockObject
     */
    private function double(array $methods)
    {
        return $this->getMockBuilder(\stdClass::class)->addMethods($methods)->getMock();
    }

    /**
     * Cover normal extensions and the generated trailing dot on an extensionless collision.
     *
     * @return array
     */
    public static function conflictNames()
    {
        return [
            'append' => ['append', 'photo_1.JPG', 'photo.JPG', null, 'photo_1.JPG'],
            'extensionless append' => ['append', 'README_1.', 'README', null, 'README_1.'],
            'rename' => ['rename', 'photo_1.JPG', 'photo.JPG', 'cover.JPG', 'cover.JPG'],
            'rename with stem' => ['rename', 'photo_1.JPG', 'photo.JPG', 'cover', 'cover.JPG'],
            'rename with dotted stem' => ['rename', 'photo_1.JPG', 'photo.JPG', 'cover.v2', 'cover.v2.JPG'],
            'replace' => ['replace', 'photo_1.JPG', 'photo.JPG', null, 'photo.JPG'],
            'extensionless rename' => ['rename', 'README_1.', 'README', 'OVERVIEW', 'OVERVIEW'],
            'extensionless replace' => ['replace', 'README_1.', 'README', null, 'README'],
            'changed original on rename' => ['rename', 'photo_1.jpg', 'photo.png', 'cover', null],
            'changed original on replace' => ['replace', 'photo_1.jpg', 'photo.png', null, null],
            'extension added to extensionless upload' => ['rename', 'README_1.', 'README', 'notes.txt', null],
            'ambiguous final extension' => ['rename', 'README_1.', 'README', 'notes.txt.', null],
            'extension added on replace' => ['replace', 'README_1.', 'README.txt', null, null]
        ];
    }
}
