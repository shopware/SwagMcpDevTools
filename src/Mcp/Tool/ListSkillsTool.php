<?php declare(strict_types=1);

namespace Swag\McpDevTools\Mcp\Tool;

use Mcp\Capability\Attribute\McpTool;
use Mcp\Schema\ToolAnnotations;
use Shopware\Core\Framework\App\AppCollection;
use Shopware\Core\Framework\App\AppEntity;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\Mcp\Attribute\McpToolGroup;
use Shopware\Core\Framework\Mcp\Context\McpContextProvider;
use Shopware\Core\Framework\Mcp\Result\McpToolResult;
use Shopware\Core\Framework\Mcp\Tool\McpToolResponse;
use Shopware\Core\Framework\Plugin\PluginCollection;
use Shopware\Core\Framework\Plugin\PluginEntity;
use Swag\McpDevTools\Mcp\Tool\Concern\LocatesSkills;

#[McpTool(
    name: 'swag-dev-tools-list-skills',
    title: 'List Skills',
    description: 'Enumerate which Shopware Agent Skills exist in this project: those shipped under .agents/skills/ plus any shipped by installed extensions. Returns a catalogue with one entry per skill: its name, a one-line description, and its source (core or extension). Use it to see which topics are covered, and to resolve an exact skill name from a topic. These skills are the authoritative source of truth for Shopware coding conventions. Returns an empty list on installs that do not ship the source (e.g. production/composer installs).',
    annotations: new ToolAnnotations(readOnlyHint: true, openWorldHint: false),
)]
#[McpToolGroup('dev-skills', description: 'List and read the Shopware Agent Skills of this project and its extensions: coding rules and workflows for Shopware development.')]
class ListSkillsTool extends McpToolResponse
{
    use LocatesSkills;

    /**
     * @param EntityRepository<PluginCollection> $pluginRepository
     * @param EntityRepository<AppCollection> $appRepository
     */
    public function __construct(
        private readonly EntityRepository $pluginRepository,
        private readonly EntityRepository $appRepository,
        private readonly string $projectDir,
        private readonly McpContextProvider $contextProvider,
    ) {
    }

    public function __invoke(): McpToolResult
    {
        $skills = $this->scanSkills($this->projectDir, $this->extensionRoots());

        return McpToolResult::success($skills, ['count' => \count($skills)]);
    }

    /**
     * @return list<array{name: string, path: string}>
     */
    private function extensionRoots(): array
    {
        $context = $this->contextProvider->getContext();
        $roots = [];

        // Extension inventory is ACL-gated data, but the skills themselves are static
        // developer documentation. Degrade to the project-dir skills rather than failing,
        // so a caller without extension privileges still gets the core skill set.
        if ($context->isAllowed('plugin:read')) {
            /** @var PluginEntity $plugin */
            foreach ($this->pluginRepository->search(new Criteria(), $context)->getEntities() as $plugin) {
                $path = $plugin->getPath();
                if ($path !== null && $path !== '') {
                    $roots[] = ['name' => $plugin->getName(), 'path' => $this->absolutePath($path)];
                }
            }
        }

        if ($context->isAllowed('app:read')) {
            /** @var AppEntity $app */
            foreach ($this->appRepository->search(new Criteria(), $context)->getEntities() as $app) {
                $roots[] = ['name' => $app->getName(), 'path' => $this->absolutePath($app->getPath())];
            }
        }

        return $roots;
    }

    private function absolutePath(string $relative): string
    {
        if (str_starts_with($relative, '/')) {
            return $relative;
        }

        return rtrim($this->projectDir, '/') . '/' . $relative;
    }
}
