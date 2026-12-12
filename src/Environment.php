<?php

declare(strict_types=1);

namespace DrupalEnvironment;

/**
 * Helpers for working with the Drupal environment.
 *
 * @method static string|bool getEnvironment()
 * @method static bool isAcquia()
 * @method static bool isPantheon()
 * @method static bool isProduction()
 * @method static bool isStaging()
 * @method static bool isDevelopment()
 * @method static bool isPreview()
 * @method static bool isTugboat()
 * @method static array<string, string>|null getIndicatorConfig()
 */
class Environment
{
    /**
     * Static cache of environment variables.
     *
     * @var array<string, string|bool|null>
     */
    protected static array $cache = [];

    /**
     * The environment class name.
     *
     * @var mixed
     */
    protected static mixed $class;

    /**
     * The currently supported environment classes.
     */
    public const CLASSES = [
        'isAcquia' => Acquia::class,
        'isPantheon' => Pantheon::class,
        'isTugboat' => Tugboat::class,
    ];

    /**
     * Determine which environment class to use.
     *
     * @return class-string<DefaultEnvironment>
     *   The class name.
     */
    public static function getEnvironmentClass(): string
    {
        if (!isset(static::$class)) {
            if ($class = static::get('DRUPAL_ENVIRONMENT_CLASS')) {
                static::$class = $class;
            } else {
                static::$class = DefaultEnvironment::class;
                // Intentionally re-assigning the class variable here so that a match
                // breaks the foreach loop, or we fall back to the default class.
                foreach (static::CLASSES as $class) {
                    assert(is_a($class, DefaultEnvironment::class, true));
                    if ($class::getEnvironment()) {
                        static::$class = $class;
                        break;
                    }
                }
            }
        }
        return static::$class;
    }

    /**
     * Provide a shortcut for calling methods on the environment classes.
     *
     * @param string $name
     *   The method name.
     * @param mixed[] $arguments
     *   The method arguments.
     *
     * @return mixed
     *   The environment class method's return value.
     */
    public static function __callStatic(string $name, array $arguments): mixed
    {
        $class = static::getEnvironmentClass();

        // Provide special case for methods like isPantheon() or isAcquia().
        if (isset(static::CLASSES[$name])) {
            return $class === static::CLASSES[$name];
        }

        return $class::$name(...$arguments);
    }

    /**
     * Get an environment variable.
     *
     * @param string $name
     *   The name of the environment variable to retrieve.
     *
     * @return string|bool|null
     *   The environment variable, if it's set.
     */
    public static function get(string $name): string|bool|null
    {
        if (!array_key_exists($name, static::$cache)) {
            static::$cache[$name] = getenv($name);
        }
        return static::$cache[$name];
    }

    /**
     * Set an environment variable.
     *
     * @param string $name
     *   The name of the environment variable to retrieve.
     * @param mixed $value
     *   The value to set the environment variable to. Set to NULL to unset.
     */
    public static function set(string $name, mixed $value = null): void
    {
        if (isset($value)) {
            static::$cache[$name] = $value;
            putenv($name . '=' . $value);
        } else {
            unset(static::$cache[$name]);
            putenv($name);
        }

        // Special handling for setting the internal class variable.
        if ($name === 'DRUPAL_ENVIRONMENT_CLASS') {
            static::reset();
            static::$class = $value;
        }
    }

    /**
     * Reset the static variables.
     *
     * This should really only be called from tests.
     */
    public static function reset(): void
    {
        // Resetting the default environment class also resets all the
        // individual environment classes since they share the static variable.
        static::getEnvironmentClass()::reset();
        // Once the environment class has been reset, we can reset here.
        static::$cache = [];
        static::$class = null;
    }

    /**
     * Determine if this is a local environment.
     *
     * @return bool
     *   TRUE if this is a local environment.
     */
    public static function isLocal(): bool
    {
        return static::getEnvironment() === 'local' || static::isDdev() || static::isLando();
    }

    /**
     * Determine if this is a CI environment.
     *
     * Most CI services set CI=true, including GitHub Actions, GitLab CI,
     * CircleCI, Bitbucket Pipelines and Buildkite. DDEV 1.25.6 and later pass
     * it into the web container. The CI variable always wins: an environment
     * class can't turn it off.
     *
     * @return bool
     *   TRUE if the CI variable is set and isn't empty or false-like ("false",
     *   "0", "no", "off"), or if the environment is "ci".
     */
    public static function isCi(): bool
    {
        $class = static::getEnvironmentClass();
        // Some build tools document CI=false as a way to turn off CI behavior,
        // and some CI services set a name instead of "true", like "woodpecker".
        return filter_var(static::get('CI'), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) !== false
            || $class::getEnvironment() === $class::CI;
    }

    /**
     * Determine if this is a DDEV environment.
     *
     * @return bool
     *   TRUE if this is a DDEV environment.
     *
     * @see https://ddev.readthedocs.io/en/latest/users/extend/custom-commands/#environment-variables-provided
     */
    public static function isDdev(): bool
    {
        return (bool) static::get('IS_DDEV_PROJECT');
    }

    /**
     * Determine if this is a Lando environment.
     *
     * @return bool
     *   TRUE if this is a Lando environment.
     *
     * @see https://docs.lando.dev/core/v3/env.html
     */
    public static function isLando(): bool
    {
        return (bool) static::get('LANDO_INFO');
    }

    /**
     * Determines whether the current request comes from the command line.
     *
     * @return bool
     *   TRUE if this request was originated in command line (cli), FALSE
     *   otherwise.
     */
    public static function isCli(): bool
    {
        return (PHP_SAPI === 'cli');
    }

    /**
     * Determines whether the current request comes from a test.
     *
     * This currently covers the following cases:
     * - When running with PHPUnit.
     * - When DRUPAL_TEST_IN_CHILD_SITE has been set to TRUE by DrupalKernel.
     * - When running with Playwright.
     *
     * @return bool
     *   TRUE if this request was originated in a test environment, FALSE
     *   otherwise.
     *
     * @see \Drupal\Core\DrupalKernel::setupDrupalTestInChildSite
     * @link https://github.com/Lullabot/playwright-drupal/
     */
    public static function isTest(): bool
    {
        return defined('PHPUNIT_COMPOSER_INSTALL')
            || defined('__PHPUNIT_PHAR__')
            // Drupal's methods of detecting if being run in a test.
            || (defined('DRUPAL_TEST_IN_CHILD_SITE') && DRUPAL_TEST_IN_CHILD_SITE)
            // @see https://github.com/Lullabot/playwright-drupal/
            || static::get('PLAYWRIGHT_SETUP');
    }

    /**
     * Tests if a command exists on the server.
     *
     * The result is cached for the rest of the request, since checking runs a
     * shell. Call reset() to check again.
     *
     * @param string $command
     *   The command to test for.
     *
     * @return bool
     *   TRUE if the command exists, or FALSE otherwise.
     */
    public static function commandExists(string $command): bool
    {
        // @todo Should this throw an error?
        if (!function_exists('shell_exec')) {
            return false;
        }
        $cid = __METHOD__ . ':' . $command;
        if (!isset(static::$cache[$cid])) {
            $command = escapeshellcmd($command);
            static::$cache[$cid] = (bool) shell_exec("command -v {$command}");
        }
        return (bool) static::$cache[$cid];
    }

    /**
     * Get the PHP memory limit in bytes.
     *
     * @return int
     *   The memory limit in bytes, or -1 if memory is unlimited.
     */
    public static function getMemoryLimit(): int
    {
        // PHP only accepts valid values for memory_limit, so this cannot fail.
        return ini_parse_quantity((string) ini_get('memory_limit'));
    }

    /**
     * Get the memory available before reaching the PHP memory limit.
     *
     * @return int
     *   The memory limit minus the memory allocated from the system, in bytes,
     *   or -1 if memory is unlimited.
     */
    public static function getAvailableMemory(): int
    {
        $limit = static::getMemoryLimit();
        return $limit === -1 ? -1 : $limit - memory_get_usage(true);
    }

    /**
     * Get the actual filename for composer.json.
     *
     * @return string
     *   The composer.json filename.
     */
    public static function getComposerFilename(): string
    {
        return static::get('COMPOSER') ?: 'composer.json';
    }

    /**
     * Get the actual filename for composer.lock.
     *
     * @return string
     *   The composer.lock filename.
     */
    public static function getComposerLockFilename(): string
    {
        $filename = static::getComposerFilename();
        return pathinfo($filename, PATHINFO_FILENAME) . '.lock';
    }

    /**
     * Get the current host name.
     *
     * @return string
     *   The current host name.
     */
    public static function getHost(): string
    {
        if (!isset(static::$cache[__METHOD__])) {
            $possibleHostSources = array('HTTP_X_FORWARDED_HOST', 'HTTP_HOST', 'SERVER_NAME', 'SERVER_ADDR');
            $sourceTransformations = array(
                "HTTP_X_FORWARDED_HOST" => function ($value) {
                    $elements = explode(',', $value);
                    return trim(end($elements));
                }
            );
            $host = '';
            foreach ($possibleHostSources as $source) {
                if (!empty($host)) {
                    break;
                }
                if (empty($_SERVER[$source])) {
                    continue;
                }
                $host = $_SERVER[$source];
                if (array_key_exists($source, $sourceTransformations)) {
                    $host = $sourceTransformations[$source]($host);
                }
            }

            // trim and remove port number from host
            // host is lowercase as per RFC 952/2181
            static::$cache[__METHOD__] = strtolower(preg_replace('/:\d+$/', '', trim($host)));
        }
        return static::$cache[__METHOD__];
    }

    /**
     * Redirect requests to a preferred domain.
     *
     * This will not redirect CLI requests.
     *
     * This does not enforce HTTPS because there should be better ways for your
     * host to do that in advance of this.
     *
     * @param string $domain
     *   The preferred domain name.
     */
    public static function enforceDomain(string $domain): void
    {
        if (!static::isCli() && static::getHost() !== $domain) {
            static::redirect('https://' . $domain . $_SERVER['REQUEST_URI']);
        }
    }

    /**
     * Terminate the current request.
     *
     * This is a separate method to allow the redirect behavior to be tested
     * without terminating the test process.
     *
     * @param string $url
     *   The URL to redirect to.
     * @param int $code
     *   The HTTP status code to use for the redirect.
     *
     * @codeCoverageIgnore
     */
    protected static function redirect(string $url, int $code = 301): never
    {
        assert($code >= 300 && $code < 400);
        if (headers_sent()) {
            throw new \RuntimeException('Cannot redirect after headers have been sent.');
        }

        // Name transaction "redirect" in New Relic for improved reporting.
        if (extension_loaded('newrelic')) {
            newrelic_name_transaction('redirect');
        }

        header($_SERVER['SERVER_PROTOCOL'] . ' ' . $code);
        header('Location: ' . $url);
        exit;
    }

    /**
     * Process a file that contains environment variables to the current environment.
     *
     * @param string $file
     *   The path to the JSON file.
     *
     * @throws \RuntimeException
     *   If the file does not exist or is not readable.
     * @throws \JsonException
     *   If the file contents is not valid JSON.
     */
    public static function processEnvironmentFileJson(string $file): void
    {
        if (!is_file($file) || !is_readable($file)) {
            throw new \RuntimeException("Environment file $file does not exist or is not readable.");
        }

        $contents = @file_get_contents($file);
        if ($contents === false) {
            throw new \RuntimeException("Environment file $file was unable to be read.");
        }

        // The depth is set intentionally low because we do not expect deeply
        // nested JSON.
        $values = json_decode($contents, true, 2, JSON_THROW_ON_ERROR);

        // We only support key value secrets that are strings.
        $values = array_filter($values, static function ($value, $key) {
            return is_string($key) && is_string($value);
        }, ARRAY_FILTER_USE_BOTH);

        foreach ($values as $name => $value) {
            static::set($name, $value);
        }
    }
}
