<?php

namespace ExpressionEngine\Tests\Service\File;

use ExpressionEngine\Model\File\File;
use ExpressionEngine\Service\File\Upload;
use ExpressionEngine\Service\Validation\Result;
use PHPUnit\Framework\TestCase;

class FileMetadataValidationTest extends TestCase
{
    /**
     * Save editable metadata and categories while keeping filesystem identity on the file model.
     *
     * @return void
     */
    public function testValidationOnlyAssignsEditableMetadata()
    {
        $metadata = ['title' => 'Vacation photo', 'description' => 'Summer', 'categories' => [2]];
        $oldPost = $_POST;
        $_POST = $metadata + ['file_name' => 'another.jpg', 'upload_location_id' => 2];

        try {
            $input = $this->getMockBuilder(\stdClass::class)->addMethods(['post'])->getMock();
            $input->method('post')->with('title')->willReturn($metadata['title']);
            ee()->setMock('input', $input);

            $file = $this->getMockBuilder(File::class)->disableOriginalConstructor()
                ->onlyMethods(['isNew', 'set', '__set', 'setCategoriesFromPost', 'validate'])->getMock();
            $file->expects($this->once())->method('set')->with($metadata);
            $file->expects($this->once())->method('__set')->with('title', $metadata['title']);
            $file->expects($this->once())->method('setCategoriesFromPost')->with([2]);
            $result = new Result();
            $file->method('validate')->willReturn($result);

            $this->assertSame($result, (new Upload())->validateFile($file));
        } finally {
            $_POST = $oldPost;
            ee()->resetMocks();
        }
    }
}
