<?php
/**
 * Builds a description of the plugin's public API, for comparison against the committed snapshot.
 *
 * The "public API" is what a theme, another plugin, or a site's custom code is meant to depend on:
 *  - classes, interfaces, and traits in src/TouchPoint-WP that are tagged `@api` in their docblock, and the constants,
 *    properties, and methods within them that are tagged `@api` (including signatures and types), whether declared in the
 *    class or inherited.  Members that are merely public or protected, but not tagged, are internal and are not tracked,
 *  - the names of WordPress filters and actions the plugin provides (apply_filters / do_action), and
 *  - the template files that themes may override.
 */

namespace tp\TouchPointWP\Tests;

use ReflectionClass;
use ReflectionMethod;
use ReflectionParameter;
use ReflectionProperty;

class ApiSurface
{
    public const SNAPSHOT_PATH = __DIR__ . '/api-surface.json';

    private static function root(): string
    {
        return dirname(__DIR__);
    }

    /**
     * @return array The complete API description.
     */
    public static function build(): array
    {
        return [
            'classes'   => self::classes(),
            'hooks'     => self::hooks(),
            'templates' => self::templates(),
        ];
    }

    /**
     * @return string[] Absolute paths of PHP files in src/TouchPoint-WP, sorted.
     */
    private static function sourceFiles(): array
    {
        $dir   = self::root() . '/src/TouchPoint-WP';
        $files = [];
        $it    = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $f) {
            if ($f->isFile() && $f->getExtension() === 'php') {
                $files[] = $f->getPathname();
            }
        }
        sort($files);
        return $files;
    }

    private static function rel(string $path): string
    {
        return str_replace('\\', '/', substr($path, strlen(self::root()) + 1));
    }

    /**
     * @param string|false|null $doc A docblock, as returned by Reflection*::getDocComment().
     *
     * @return bool Whether the docblock includes an `@api` tag.
     */
    private static function isApi($doc): bool
    {
        return is_string($doc) && preg_match('/^[\s\/*]*@api\b/m', $doc) === 1;
    }

    /**
     * Whether a class member is API.  Members a class inherits count, since a caller doesn't care which class declares
     * what it calls.  A member is API if its own docblock is tagged `@api`, or if it overrides or implements a member that
     * is, so an override doesn't have to repeat the tag.
     *
     * @param ReflectionClass   $rc   The class being described.
     * @param string            $kind 'constant', 'property', or 'method'.
     * @param string            $name The member's name.
     * @param string|false|null $doc  The member's own docblock, as returned by Reflection*::getDocComment().
     *
     * @return bool
     */
    private static function isApiMember(ReflectionClass $rc, string $kind, string $name, $doc): bool
    {
        if (self::isApi($doc)) {
            return true;
        }
        $ancestors = array_merge(array_values(class_parents($rc->getName()) ?: []), array_values(class_implements($rc->getName()) ?: []));
        foreach ($ancestors as $ancestor) {
            $arc = new ReflectionClass($ancestor);
            if ($kind === 'method' && $arc->hasMethod($name) && self::isApi($arc->getMethod($name)->getDocComment())) {
                return true;
            }
            if ($kind === 'property' && $arc->hasProperty($name) && self::isApi($arc->getProperty($name)->getDocComment())) {
                return true;
            }
            if ($kind === 'constant' && $arc->hasConstant($name) && self::isApi($arc->getReflectionConstant($name)->getDocComment())) {
                return true;
            }
        }
        return false;
    }

    private static function classes(): array
    {
        $before = array_merge(get_declared_classes(), get_declared_interfaces(), get_declared_traits());
        foreach (self::sourceFiles() as $file) {
            require_once $file;
        }
        $after = array_merge(get_declared_classes(), get_declared_interfaces(), get_declared_traits());

        $out = [];
        foreach (array_diff($after, $before) as $name) {
            $rc = new ReflectionClass($name);
            if ($rc->isInternal() || strpos($rc->getFileName(), self::root() . DIRECTORY_SEPARATOR . 'src') !== 0) {
                continue;
            }
            $desc = self::describeClass($rc);
            if ($desc !== null) {
                $out[$name] = $desc;
            }
        }
        ksort($out);
        return $out;
    }

    /**
     * @return ?array A description of the class's tagged API, or null if neither the class nor any of its members are
     *                tagged `@api`.
     */
    private static function describeClass(ReflectionClass $rc): ?array
    {
        $tagged = self::isApi($rc->getDocComment());
        $d      = ['api' => $tagged];

        if ($tagged) {
            $kind = $rc->isInterface() ? 'interface' : ($rc->isTrait() ? 'trait' : 'class');
            $d    += [
                'kind'       => $kind,
                'abstract'   => $kind === 'class' && $rc->isAbstract(),
                'final'      => $rc->isFinal(),
                'parent'     => $rc->getParentClass() ? $rc->getParentClass()->getName() : null,
                'interfaces' => $rc->getInterfaceNames(),
                'traits'     => $rc->getTraitNames(),
            ];
            sort($d['interfaces']);
            sort($d['traits']);
        }

        $d['constants'] = [];
        foreach ($rc->getReflectionConstants() as $c) {
            if ($c->isPrivate() || !self::isApiMember($rc, 'constant', $c->getName(), $c->getDocComment())) {
                continue;
            }
            $d['constants'][$c->getName()] = [
                'visibility' => $c->isProtected() ? 'protected' : 'public',
                'final'      => method_exists($c, 'isFinal') ? $c->isFinal() : false,
                'value'      => self::normalizeValue($c->getValue()),
            ];
        }
        ksort($d['constants']);

        $defaults        = $rc->getDefaultProperties();
        $d['properties'] = [];
        foreach ($rc->getProperties() as $p) {
            if ($p->isPrivate() || !self::isApiMember($rc, 'property', $p->getName(), $p->getDocComment())) {
                continue;
            }
            $d['properties'][$p->getName()] = self::describeProperty($p, $defaults);
        }
        ksort($d['properties']);

        $d['methods'] = [];
        foreach ($rc->getMethods() as $m) {
            if ($m->isPrivate() || !self::isApiMember($rc, 'method', $m->getName(), $m->getDocComment())) {
                continue;
            }
            $d['methods'][$m->getName()] = self::describeMethod($m);
        }
        ksort($d['methods']);

        if (!$tagged && !$d['constants'] && !$d['properties'] && !$d['methods']) {
            return null;
        }

        return $d;
    }

    private static function describeProperty(ReflectionProperty $p, array $defaults): array
    {
        return [
            'visibility' => $p->isProtected() ? 'protected' : 'public',
            'static'     => $p->isStatic(),
            'type'       => $p->hasType() ? (string)$p->getType() : null,
            'default'    => array_key_exists($p->getName(), $defaults) ? self::normalizeValue($defaults[$p->getName()]) : null,
        ];
    }

    private static function describeMethod(ReflectionMethod $m): array
    {
        $params = [];
        foreach ($m->getParameters() as $param) {
            $params[] = self::describeParam($param);
        }
        return [
            'visibility' => $m->isProtected() ? 'protected' : 'public',
            'static'     => $m->isStatic(),
            'abstract'   => $m->isAbstract(),
            'final'      => $m->isFinal(),
            'returnType' => $m->hasReturnType() ? (string)$m->getReturnType() : null,
            'returnsRef' => $m->returnsReference(),
            'parameters' => $params,
        ];
    }

    private static function describeParam(ReflectionParameter $p): array
    {
        $default = null;
        if ($p->isDefaultValueAvailable()) {
            $default = $p->isDefaultValueConstant()
                ? 'const:' . $p->getDefaultValueConstantName()
                : self::normalizeValue($p->getDefaultValue());
        }
        return [
            'name'     => $p->getName(),
            'type'     => $p->hasType() ? (string)$p->getType() : null,
            'optional' => $p->isOptional(),
            'default'  => $default,
            'byRef'    => $p->isPassedByReference(),
            'variadic' => $p->isVariadic(),
        ];
    }

    /**
     * Makes a value JSON-stable.
     *
     * @param mixed $v
     *
     * @return mixed
     */
    private static function normalizeValue($v)
    {
        if (is_array($v)) {
            return array_map([self::class, 'normalizeValue'], $v);
        }
        if (is_float($v) && !is_finite($v)) {
            return 'float:' . var_export($v, true); // JSON can't represent INF or NAN.
        }
        if (is_object($v)) {
            return 'object:' . get_class($v);
        }
        return $v;
    }

    /**
     * The plugin's hook prefix, and its token, as defined in TouchPointWP.  Hooks are written in the source either as
     * literals ('tp_use_css') or as concatenations with these constants (TouchPointWP::HOOK_PREFIX . 'use_css'), and
     * are compared here by their resolved names.
     */
    private const HOOK_PREFIX     = 'tp_';
    private const SETTINGS_PREFIX = 'tp_';
    private const TOKEN       = 'TouchPointWP';

    /**
     * Converts the first argument of apply_filters / do_action, as written in the source, to the hook's name.
     *
     * @param string $expr The argument expression.
     *
     * @return string The hook name.  If it is built dynamically, the dynamic part is left as written in the source.
     */
    private static function normalizeHookName(string $expr): string
    {
        $expr = preg_replace('/\s+/', '', $expr);
        $expr = str_replace('"', "'", $expr);
        // Resolve the plugin's constants, so "TouchPointWP::HOOK_PREFIX.'x'" and "'tp_x'" are the same hook.
        $expr = preg_replace('#(?:[\w\\\\]+::|\$this->parent::)HOOK_PREFIX\.\'#', "'" . self::HOOK_PREFIX, $expr);
        $expr = preg_replace('#(?:[\w\\\\]+::|\$this->parent::)SETTINGS_PREFIX\.\'#', "'" . self::SETTINGS_PREFIX, $expr);
        $expr = preg_replace('#(?:[\w\\\\]+::|\$this->parent::)TOKEN\.\'#', "'" . self::TOKEN, $expr);
        // A plain literal is just its text.
        if (preg_match("/^'([^']*)'$/", $expr, $lit)) {
            return $lit[1];
        }
        // Built dynamically: drop the string-literal quotes and joining dots, leaving e.g. tp_include_script_strtolower($name).
        $expr = str_replace(["'.", ".'"], '', $expr);
        return str_replace("'", '', $expr);
    }

    /**
     * @return string[] Names (resolved) of filters and actions the plugin offers, sorted.
     */
    private static function hooks(): array
    {
        $files   = self::sourceFiles();
        $files[] = self::root() . '/touchpoint-wp.php';
        foreach (self::templateFiles() as $t) {
            $files[] = $t;
        }
        $found = [];
        foreach (array_unique($files) as $file) {
            $src = file_get_contents($file);
            // Match the first argument of apply_filters / do_action, up to the first top-level comma.
            if (preg_match_all('/\b(apply_filters|do_action)(?:_ref_array)?\s*\(\s*((?:[^,()]|\([^()]*\))+)/', $src, $mm, PREG_SET_ORDER)) {
                foreach ($mm as $m) {
                    $name = self::normalizeHookName($m[2]);
                    // Only hooks the plugin owns; WordPress core and third-party hooks it merely calls aren't its API.
                    if (strpos($name, self::HOOK_PREFIX) === 0 || strpos($name, self::TOKEN . '_') === 0) {
                        $found[$m[1] . ':' . $name] = true;
                    }
                }
            }
        }
        $names = array_keys($found);
        sort($names);
        return $names;
    }

    /**
     * @return string[] Absolute paths of everything under src/templates.
     */
    private static function templateFiles(): array
    {
        $dir = self::root() . '/src/templates';
        $out = [];
        $it  = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $f) {
            if ($f->isFile()) {
                $out[] = $f->getPathname();
            }
        }
        sort($out);
        return $out;
    }

    /**
     * @return string[] Template files (relative to src/templates) that themes can override, sorted.
     */
    private static function templates(): array
    {
        $prefix = self::root() . '/src/templates/';
        $prefix = str_replace('\\', '/', $prefix);
        $out    = [];
        foreach (self::templateFiles() as $f) {
            $out[] = substr(str_replace('\\', '/', $f), strlen($prefix));
        }
        sort($out);
        return $out;
    }

    public static function encode(array $api): string
    {
        return json_encode($api, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR) . "\n";
    }
}
