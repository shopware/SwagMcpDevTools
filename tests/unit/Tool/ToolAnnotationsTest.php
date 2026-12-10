<?php declare(strict_types=1);

namespace Swag\McpDevTools\Tests\Unit\Tool;

use Mcp\Capability\Attribute\McpTool;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Swag\McpDevTools\Mcp\Tool\ListExtensionsTool;
use Swag\McpDevTools\Mcp\Tool\ListSkillsTool;
use Swag\McpDevTools\Mcp\Tool\LoadSkillTool;
use Swag\McpDevTools\Mcp\Tool\LogSearchTool;
use Swag\McpDevTools\Mcp\Tool\LogStreamTool;
use Swag\McpDevTools\Mcp\Tool\NotificationsTool;
use Swag\McpDevTools\Mcp\Tool\ScaffoldTool;

/**
 * Pins the tool annotations clients receive in `tools/list`. Clients ask the user before every call of a
 * tool that is not marked read-only. None of these tools changes anything, so all of them are read-only.
 *
 * @internal
 */
final class ToolAnnotationsTest extends TestCase
{
    /**
     * @param class-string $toolClass
     */
    #[DataProvider('toolProvider')]
    public function testToolIsAnnotatedReadOnly(string $toolClass): void
    {
        $attributes = (new \ReflectionClass($toolClass))->getAttributes(McpTool::class);
        static::assertCount(1, $attributes);

        $annotations = $attributes[0]->newInstance()->annotations;
        static::assertNotNull($annotations, \sprintf('%s must declare annotations.', $toolClass));
        static::assertSame(['readOnlyHint' => true, 'openWorldHint' => false], $annotations->jsonSerialize());
    }

    /**
     * @return array<string, array{class-string}>
     */
    public static function toolProvider(): array
    {
        return [
            'ListExtensionsTool' => [ListExtensionsTool::class],
            'ListSkillsTool' => [ListSkillsTool::class],
            'LoadSkillTool' => [LoadSkillTool::class],
            'LogSearchTool' => [LogSearchTool::class],
            'LogStreamTool' => [LogStreamTool::class],
            'NotificationsTool' => [NotificationsTool::class],
            'ScaffoldTool' => [ScaffoldTool::class],
        ];
    }
}
