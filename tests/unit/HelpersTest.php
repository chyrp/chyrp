<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * includes/helpers.php loads the topic files in includes/helpers/ and
 * defines the same functions as before the split, without the schema ones,
 * which install.php and upgrade.php load from helpers/schema.php. Each test
 * runs in its own process.
 */
#[RunTestsInSeparateProcesses]
final class HelpersTest extends UnitTestCase {
    private const HELPERS = [
        '__', '_f', '_p', 'arr2xml', 'asset_url', 'camelize', 'cancel_module', 'check_captcha', 'checked', 'clear_output', 'comma_sep',
        'database_error', 'datetime', 'decamelize', 'delete_dir', 'depluralize', 'deprecated', 'email', 'emote', 'error',
        'error_panicker', 'exception_origin', 'extension_info', 'fallback', 'feather_enabled', 'fetch_url', 'fix', 'fix_xml', 'form_number',
        'generate_captcha', 'get_gravatar', 'get_public_remote', 'get_remote', 'get_timezone', 'grab_urls',
        'harmless_html', 'harmless_tags', 'init_extensions', 'ip_in_range',
        'is_executable_extension', 'is_https', 'is_public_ip', 'is_upload_name', 'keywords', 'lang_code', 'list_notate',
        'load_translator', 'logged_in', 'match_it', 'module_enabled', 'normalize', 'now', 'oneof',
        'pingback_source', 'pingback_url', 'plain_html', 'plain_text', 'pluralize', 'public_address', 'raise_memory_limit', 'random', 'redirect', 'refuse_frames', 'relative_time',
        'safe_html', 'same_origin', 'sanitize', 'sanitize_html', 'selected', 'self_url',
        'send_pingbacks', 'session', 'set_locale', 'set_timezone', 'show_403', 'show_404', 'store_file', 'strftime_format',
        'time_in_timezone', 'timer_start', 'timer_stop', 'timezones', 'trackback_respond', 'trackback_send',
        'truncate', 'typed_keyword', 'uncaught_exception', 'unfix', 'unique_filename', 'unreadable_config', 'unused_url', 'upload', 'upload_from_url', 'uploaded', 'url',
        'url_is_under', 'valid_email', 'valid_key', 'web_address', 'when', 'xml2arr', 'xml_text',
    ];

    private const SCHEMA = [
        'add_index', 'add_posts_status_index', 'add_url_index', 'add_users_email_index', 'add_users_lower_index',
        'htaccess_has_rules', 'htaccess_rules', 'shared_urls', 'shared_user_emails', 'shared_user_logins', 'writable_docs',
    ];

    /** @return array<string, string> The functions defined under includes/helpers*, by name, with their file. */
    private static function helperFunctions(): array {
        $includes = realpath(self::ROOT.'/includes');
        $functions = [];
        foreach (get_defined_functions()['user'] as $name) {
            $file = (new \ReflectionFunction($name))->getFileName();
            if (strpos($file, $includes.'/helpers') === 0)
                $functions[$name] = substr($file, strlen($includes) + 1);
        }
        ksort($functions);
        return $functions;
    }

    public function testHelpersDefinesTheSameFunctionsWithoutTheSchemaOnes(): void {
        $functions = self::helperFunctions();
        $this->assertSame(self::HELPERS, array_keys($functions));
        $this->assertNotContains('helpers.php', $functions);
    }

    public function testTheSchemaFunctionsComeFromSchemaPhp(): void {
        self::load('helpers/schema.php');
        $schema = array_intersect_key(self::helperFunctions(), array_flip(self::SCHEMA));
        $this->assertSame(array_fill_keys(self::SCHEMA, 'helpers/schema.php'), $schema);
    }
}
