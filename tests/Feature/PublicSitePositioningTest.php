<?php

declare(strict_types=1);

namespace Tests\Feature;

use DOMDocument;
use DOMElement;
use DOMXPath;
use Tests\TestCase;

final class PublicSitePositioningTest extends TestCase
{
    public function test_public_positioning_leads_with_the_library_and_provider_choice(): void
    {
        foreach (['README.md', 'site/index.html', 'site/llms.txt', 'site/README.md', 'package.json', 'composer.json'] as $path) {
            $copy = file_get_contents(base_path($path));
            $this->assertIsString($copy);
            $this->assertStringContainsString('self-hosted', $copy, $path);
            $this->assertStringContainsString('workspace', $copy, $path);
            $this->assertStringContainsString('AI-generated', $copy, $path);
        }

        $xpath = $this->page('site/index.html');
        $this->assertSame('A home for everything you build with AI.', $xpath->evaluate('normalize-space(//h1)'));
        $intro = $xpath->evaluate('normalize-space(//div[@class="hero-copy"])');
        $this->assertIsString($intro);
        $this->assertStringContainsString('one-pager', $intro);
        $this->assertStringContainsStringIgnoringCase('full-text search', $intro);
        $this->assertStringContainsString('AI agents', $intro);
        $this->assertStringContainsString('MCP', $intro);
        $this->assertStringContainsString('switch AI providers', $intro);
        $this->assertStringContainsString('version history', $intro);
        $this->assertStringNotContainsString('Claude', $intro);
        $this->assertStringNotContainsString('Codex', $intro);
        $hero = $xpath->evaluate('normalize-space(//section[@id="top"])');
        $this->assertIsString($hero);
        foreach (['Open source', 'self-hosted', 'library', 'tools and documents', 'Self-host ArtifactFlow', 'How it works'] as $required) {
            $this->assertStringContainsString($required, $hero);
        }
        $product = $xpath->evaluate('normalize-space(//section[@id="product"])');
        $this->assertIsString($product);
        foreach (['HTML', 'Claude', 'Codex', 'same link'] as $required) {
            $this->assertStringContainsString($required, $product);
        }
        $this->assertSame('/self-hosting/#local', $xpath->evaluate('string(//section[@id="top"]//a[1]/@href)'));
        $exampleUrl = $xpath->evaluate('normalize-space(//div[@class="planner-head"]//code[not(ancestor::a)])');
        $this->assertIsString($exampleUrl);
        $this->assertMatchesRegularExpression('~^https://team\.example/pages/[0-7][0-9a-hjkmnp-tv-z]{25}$~', $exampleUrl);
        $this->assertSame('/assets/app-artifact-live.jpg', $xpath->evaluate('string(//img[@fetchpriority="high"]/@src)'));
        $this->assertSame('https://github.com/Gadsotek/artifactflow', $xpath->evaluate('string(//header//a[contains(., "GitHub")]/@href)'));
        $this->assertStringNotContainsString('Built first for executable HTML', $hero);
    }

    public function test_search_examples_match_words_inside_pages_even_when_their_titles_differ(): void
    {
        $xpath = $this->page('site/index.html');
        $queries = $xpath->query('//section[@id="top"]//input[@name="example-query"]');
        $this->assertNotFalse($queries);
        $this->assertCount(3, $queries);
        foreach ($queries as $query) {
            $this->assertInstanceOf(DOMElement::class, $query);
            $phrase = $xpath->evaluate('normalize-space(..)', $query);
            $this->assertIsString($phrase);
            $this->assertNotSame('', $phrase);
            $result = sprintf('//*[@id="%s"]', $query->getAttribute('aria-controls'));
            $title = $xpath->evaluate("normalize-space({$result}/h3)");
            $this->assertIsString($title);
            $this->assertNotSame('', $title);
            $this->assertStringNotContainsStringIgnoringCase($phrase, $title);
            $this->assertSame($phrase, $xpath->evaluate("normalize-space({$result}/p/mark)"));
        }
    }

    public function test_homepage_keeps_the_product_story_ahead_of_format_and_security_detail(): void
    {
        $xpath = $this->page('site/index.html');
        $main = $xpath->evaluate('string(//main)');
        $this->assertIsString($main);
        $this->assertLessThan(480, str_word_count($main));
        foreach (['Claude', 'Codex', 'shared workspace', 'without Git', 'AI subscription', 'MCP-compatible', 'no automatic chat import', 'retention', 'default-off PDF, XLSX, and DOCX', 'not independently audited'] as $required) {
            $this->assertStringContainsString($required, $main);
        }

        $html = file_get_contents(base_path('site/index.html'));
        $this->assertIsString($html);
        $previous = -1;
        foreach (['top', 'product', 'features', 'agents', 'gallery', 'sharing', 'safety', 'self-host'] as $id) {
            $position = strpos($html, sprintf('id="%s"', $id));
            $this->assertIsInt($position);
            $this->assertGreaterThan($previous, $position);
            $previous = $position;
        }
        $this->assertStringNotContainsString('artifactflow.untrusted_data', $html);
        $this->assertStringNotContainsString('No public sharing,', $html);
    }

    public function test_feature_overview_explains_rollback_and_external_sharing_outside_the_faq(): void
    {
        $xpath = $this->page('site/index.html');
        $overview = $xpath->evaluate('normalize-space(//*[@id="features" and not(ancestor::details)])');
        $this->assertIsString($overview);
        foreach (['rollback', 'version', 'external', 'expiring', 'one-time', 'off by default'] as $required) {
            $this->assertStringContainsStringIgnoringCase($required, $overview);
        }
        $this->assertSame('/roadmap/#now', $xpath->evaluate('string(//*[@id="features"]/h2/a/@href)'));
        $workflow = $this->page('site/workflow/index.html');
        $restore = $workflow->evaluate('normalize-space(//*[@id="versions"])');
        $this->assertIsString($restore);
        foreach (['v1', 'v3', 'retention'] as $required) {
            $this->assertStringContainsString($required, $restore);
        }
    }

    public function test_feature_overview_leads_with_search_agent_discovery_and_provider_choice(): void
    {
        $home = $this->page('site/index.html');
        $links = $home->query('//*[@id="features"]//h3/a');
        $this->assertNotFalse($links);
        $this->assertCount(3, $links);
        foreach (['#search', '/workflow/#discovery', '/workflow/#reuse'] as $index => $destination) {
            $link = $links->item($index);
            $this->assertInstanceOf(DOMElement::class, $link);
            $this->assertSame($destination, $link->getAttribute('href'));
        }
    }

    public function test_workflow_shows_an_agent_finding_existing_work_from_a_question(): void
    {
        $workflow = $this->page('site/workflow/index.html');
        $example = '//*[@id="find"]//figure[@id="discovery"]';
        $question = $workflow->evaluate("normalize-space({$example}/blockquote)");
        $this->assertIsString($question);
        $this->assertStringContainsString('sprint capacity?', $question);
        $this->assertStringNotContainsString('planner', $question);
        $this->assertStringNotContainsString('guide', $question);
        $results = $workflow->evaluate("normalize-space({$example}/ul)");
        $this->assertIsString($results);
        foreach (['Sprint capacity planner', 'HTML', 'Sprint capacity calculation guide', 'Markdown'] as $term) {
            $this->assertStringContainsString($term, $results);
        }
        $discovery = $workflow->evaluate('normalize-space(//*[@id="find"])');
        $this->assertIsString($discovery);
        $this->assertStringContainsString('search and read', $discovery);
        $this->assertStringContainsString('42 focused days', $discovery);
    }

    public function test_related_pages_and_scoped_mcp_work_are_visible_in_the_feature_overview(): void
    {
        $home = $this->page('site/index.html');
        $this->assertSame('/roadmap/#relationships', $home->evaluate('string(//*[@id="features"]//a[.="Connect pages"]/@href)'));
        $this->assertSame('/mcp/', $home->evaluate('string(//*[@id="agents"]//a/@href)'));
        $relations = $this->page('site/roadmap/index.html')->evaluate('normalize-space(//*[@id="relationships"])');
        $this->assertIsString($relations);
        foreach (['Complements', 'Replaces', 'Conflicts with', 'Is derived from', 'review'] as $label) {
            $this->assertStringContainsString($label, $relations);
        }
        $example = $this->page('site/mcp/index.html')->evaluate('normalize-space(//section[@id="example"])');
        $this->assertIsString($example);
        foreach (['find_related', 'include_superseded', 'mcp:organize', 'mcp:update', 'review', 'list_versions', 'base_version_uid', 'source_changed'] as $term) {
            $this->assertStringContainsString($term, $example);
        }
    }

    public function test_homepage_explains_the_distinct_sharing_modes_and_delivery_limits(): void
    {
        $copy = $this->page('site/index.html')->evaluate('string(//section[@id="sharing"])');
        $this->assertIsString($copy);
        foreach (['disabled by default', 'workspace roles', 'page permissions', 'Multiple viewing sessions', 'exactly one successful redemption', 'no time-based expiry', 'established session', 'manually revocable', 'does not verify recipient identity', 'cannot retract content already delivered'] as $required) {
            $this->assertStringContainsString($required, $copy);
        }
    }

    public function test_public_pages_keep_styles_and_executable_scripts_in_external_files(): void
    {
        $pages = glob(base_path('site/{,*/,guides/*/}index.html'), GLOB_BRACE);
        $this->assertIsArray($pages);
        $this->assertCount(10, $pages);
        foreach ($pages as $path) {
            $xpath = $this->page($path, false);
            $inline = $xpath->query('//style | //*[@style] | //script[not(@src) and not(@type="application/ld+json")]');
            $this->assertNotFalse($inline);
            $this->assertSame(0, $inline->length, $path);
            $this->assertSame('#main', $xpath->evaluate('string(//a[@class="skip-link"]/@href)'), $path);
        }
    }

    public function test_readme_is_a_concise_entry_point_with_operational_details_linked(): void
    {
        $readme = file_get_contents(base_path('README.md'));
        $this->assertIsString($readme);
        $this->assertLessThan(850, str_word_count($readme));
        $intro = strstr($readme, '## Try it locally', true);
        $this->assertIsString($intro);
        $this->assertLessThan(160, str_word_count($intro));
        $this->assertStringContainsStringIgnoringCase('full-text search', $intro);
        $this->assertStringContainsStringIgnoringCase('roll back', $intro);
        $this->assertStringContainsStringIgnoringCase('share externally', $intro);
        foreach (['A home for everything you build with AI.', 'open-source', 'across AI providers', 'one-pager', 'Claude', 'Codex', 'single-file HTML', 'site/assets/app-artifact-live.jpg'] as $required) {
            $this->assertStringContainsString($required, $intro);
        }
        $this->assertStringNotContainsString('—', $readme);
        foreach (['make up', 'make shell', 'artifactflow:install', 'make doctor', 'two separate HTTPS origins', 'default-off', 'AGPL', 'docs/OPERATIONS.md', 'CONTRIBUTING.md'] as $required) {
            $this->assertStringContainsString($required, $readme);
        }
    }

    public function test_mcp_examples_keep_current_write_and_provenance_requirements(): void
    {
        $xpath = $this->page('site/mcp/index.html');
        $updates = $xpath->query('//pre[@data-mcp-step="update" or @data-mcp-step="conflict"]');
        $this->assertNotFalse($updates);
        $requests = 0;
        foreach ($updates as $block) {
            $this->assertInstanceOf(DOMElement::class, $block);
            if (str_contains($block->textContent, '"base_version_uid"')) {
                $this->assertStringContainsString('"change_summary"', $block->textContent);
                ++$requests;
            }
        }
        $this->assertSame(2, $requests);
        $copy = $xpath->evaluate('string(//main)');
        $this->assertIsString($copy);
        $this->assertStringContainsString('partial', $copy);
        $this->assertStringNotContainsString('MCP cannot list or revoke shares', $copy);
        $this->assertStringContainsString('version_uid', $copy);
        $this->assertStringNotContainsString('cannot manage page access, archive, hard-delete', $copy);
        $this->assertStringNotContainsString('An AI claim requires a provider and exact provider-defined model ID.', $copy);
    }

    public function test_public_installation_guidance_links_to_the_podman_reference_deployment(): void
    {
        $url = 'https://github.com/Gadsotek/artifactflow-podman';
        $readme = file_get_contents(base_path('README.md'));
        $this->assertIsString($readme);
        $this->assertStringContainsString(sprintf('[Podman reference deployment](%s)', $url), $readme);

        foreach (['site/index.html', 'site/self-hosting/index.html'] as $path) {
            $links = $this->page($path)->evaluate(sprintf('count(//main//a[@href="%s"])', $url));
            $this->assertSame(1.0, $links, $path);
        }

        $home = $this->page('site/index.html');
        $local = '//*[@id="self-host"]//article[h3="Try locally"]';
        $team = '//*[@id="self-host"]//article[h3="Deploy for a team"]';
        $this->assertSame('/self-hosting/#local', $home->evaluate("string({$local}/a/@href)"));
        $this->assertTrue($home->evaluate("contains({$local}/p, 'Docker Compose')"));
        $this->assertSame($url, $home->evaluate("string({$team}/a/@href)"));
        $this->assertTrue($home->evaluate("contains({$team}/p, 'Podman')"));
    }

    public function test_workflow_has_a_readable_visual_journey_without_requiring_javascript(): void
    {
        $xpath = $this->page('site/workflow/index.html');
        $steps = $xpath->query('//ol[@class="journey-steps"]/li');
        $this->assertNotFalse($steps);
        $this->assertSame(6, $steps->length);
        foreach (['create', 'identity', 'find', 'share', 'reuse', 'versions', 'metadata', 'provenance'] as $id) {
            $targets = $xpath->query(sprintf('//*[@id="%s"]', $id));
            $this->assertNotFalse($targets);
            $this->assertSame(1, $targets->length);
        }
        $copy = $xpath->evaluate('string(//main)');
        $this->assertIsString($copy);
        $this->assertLessThan(450, str_word_count($copy));
        $this->assertStringContainsString('Illustrative workflow', $copy);
        $this->assertStringContainsString('no automatic chat import', $copy);
        $this->assertStringContainsString('Claude', $copy);
        $this->assertStringContainsString('Codex', $copy);
        $this->assertStringContainsString('planned leave', $copy);
        $this->assertStringContainsString('pinned', $copy);
    }

    private function page(string $path, bool $relative = true): DOMXPath
    {
        $html = file_get_contents($relative ? base_path($path) : $path);
        $this->assertIsString($html);
        $document = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $loaded = $document->loadHTML($html, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $this->assertTrue($loaded);

        return new DOMXPath($document);
    }
}
