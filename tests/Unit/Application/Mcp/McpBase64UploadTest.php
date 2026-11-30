<?php

declare(strict_types=1);

namespace Tests\Unit\Application\Mcp;

use App\Application\Mcp\McpBase64Upload;
use App\Domain\DomainRuleViolation;
use PHPUnit\Framework\TestCase;

final class McpBase64UploadTest extends TestCase
{
    public function test_canonicality_and_decoded_size_have_distinct_errors(): void
    {
        $this->assertSame('ab', McpBase64Upload::decode('YWI=', 'pdf_base64', 2));
        foreach ([
            ['YWJj', 'received 3 decoded bytes, exceeding the 2-byte upload limit'],
            ['YWJjZA==', 'received 8 Base64 characters'],
            ['YWI', 'must be canonical Base64'],
            ['Y W I=', 'received 6 Base64 characters'],
        ] as [$encoded, $expected]) {
            try {
                McpBase64Upload::decode($encoded, 'pdf_base64', 2);
                $this->fail('The invalid upload should have been rejected.');
            } catch (DomainRuleViolation $failure) {
                $this->assertStringContainsString($expected, $failure->getMessage());
            }
        }
    }
}
