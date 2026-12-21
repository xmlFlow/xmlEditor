<?php

/**
 * Minimal stand-ins for the OJS 3.4 / pkp-lib classes the pubReady comments
 * glue touches (Application, Repo, DB, Mail, Mailable, Handler, Form, ...).
 *
 * CI runs `phpunit tests` without an OJS checkout, so the glue cannot reach
 * the real classes. Load this file ONLY inside a test that runs in a separate
 * process (#[RunInSeparateProcess]): it declares global OJS class names, and
 * those must not leak into the tests that check behaviour without OJS.
 *
 * Every stand-in records what the code under test asked of it; names,
 * constants and signatures follow lib/pkp of OJS 3.4 (checked against
 * stable-3_4_0), but only as far as the glue uses them.
 */

namespace {
    if (!defined('PKP_STRICT_MODE')) {
        define('PKP_STRICT_MODE', true);
    }

    /** Shared state of the stand-ins: one test, one process. */
    final class OjsStub
    {
        /** @var list<array{key: string, params: array, locale: ?string}> */
        public static array $translated = [];

        public static function reset(): void
        {
            self::$translated = [];
            \APP\core\Application::$instance = null;
            \APP\core\Services::$services = [];
            \APP\facades\Repo::$repos = [];
            \Illuminate\Support\Facades\DB::reset();
            \Illuminate\Support\Facades\Mail::$sent = [];
            \Illuminate\Support\Facades\Mail::$failure = null;
            \PKP\db\DAORegistry::$daos = [];
            \PKP\plugins\Hook::$added = [];
            \APP\notification\NotificationManager::$created = [];
            \APP\template\TemplateManager::$instance = null;
        }
    }

    /** Thrown where OJS would send its own error page and exit. */
    final class OjsStubExit extends \RuntimeException
    {
    }

    /** A signed-in OJS user; hasRole() answers from $roles [contextId => roleIds]. */
    final class FakeOjsUser
    {
        public array $hasRoleCalls = [];

        public function __construct(public int $id = 17, public string $fullName = 'Jana Novak', public array $roles = [])
        {
        }

        public function getId()
        {
            return $this->id;
        }

        public function getFullName()
        {
            return $this->fullName;
        }

        public function hasRole($roleIds, $contextId)
        {
            $this->hasRoleCalls[] = [$roleIds, $contextId];
            return (bool) array_intersect($roleIds, $this->roles[$contextId] ?? []);
        }
    }

    /** The parts of PKPRequest the comments page and hooks use. */
    final class FakeOjsRequest
    {
        public bool $post = true;
        public bool $csrf = true;
        public array $userVars = [];
        public array $redirects = [];
        public array $notFound = [];
        public array $denied = [];
        public string $requestedPage = 'workflow';

        public function __construct(public $context = null, public $user = null)
        {
        }

        public function getContext()
        {
            return $this->context;
        }

        public function getUser()
        {
            return $this->user;
        }

        public function isPost()
        {
            return $this->post;
        }

        public function checkCSRF()
        {
            return $this->csrf;
        }

        public function getUserVar($key)
        {
            return $this->userVars[$key] ?? null;
        }

        public function getRequestedPage()
        {
            return $this->requestedPage;
        }

        public function getBaseUrl()
        {
            return 'https://ojs.example';
        }

        public function url($context = null, $page = null, $op = null, $path = null)
        {
            return 'https://ojs.example/' . $page . '/' . $op . '/' . implode('/', (array) $path);
        }

        public function redirectUrl($url)
        {
            $this->redirects[] = $url;
        }

        public function getDispatcher()
        {
            $request = $this;
            return new class ($request) {
                public function __construct(private $request)
                {
                }

                public function handle404()
                {
                    $this->request->notFound[] = true;
                    throw new OjsStubExit('404');
                }
            };
        }

        public function getRouter()
        {
            $request = $this;
            return new class ($request) {
                public function __construct(private $request)
                {
                }

                public function handleAuthorizationFailure($request, $message)
                {
                    $this->request->denied[] = $message;
                    throw new OjsStubExit('403');
                }
            };
        }
    }

    /** Translation: the key, plus the params as JSON when there are any. */
    function __($key, $params = [], $locale = null)
    {
        OjsStub::$translated[] = ['key' => (string) $key, 'params' => (array) $params, 'locale' => $locale];
        return $params ? $key . json_encode($params) : (string) $key;
    }
}

namespace APP\core {
    class Application
    {
        public const ROUTE_PAGE = 'page';
        public const CONTEXT_SITE = 0;

        public static ?object $instance = null;

        public static function get()
        {
            return self::$instance;
        }
    }

    class Services
    {
        public static array $services = [];

        public static function get($name)
        {
            return self::$services[$name];
        }
    }
}

namespace APP\facades {
    class Repo
    {
        public static array $repos = [];

        public static function __callStatic($name, $args)
        {
            if (!isset(self::$repos[$name])) {
                throw new \RuntimeException('no repository ' . $name);
            }
            return self::$repos[$name];
        }
    }
}

namespace Illuminate\Support\Facades {
    /** Records the query chain; get() answers $rows, pluck() answers $pluck. */
    class DB
    {
        /** @var list<list<array>> one entry per query: its calls in order */
        public static array $queries = [];
        public static iterable $rows = [];
        public static array $pluck = [];

        public static function reset(): void
        {
            self::$queries = [];
            self::$rows = [];
            self::$pluck = [];
        }

        public static function table($table)
        {
            $index = count(self::$queries);
            self::$queries[$index] = [['table', $table]];
            return new class ($index) {
                public function __construct(private int $index)
                {
                }

                public function __call($name, $args)
                {
                    DB::$queries[$this->index][] = array_merge([$name], $args);
                    if ($name === 'get') {
                        return DB::$rows;
                    }
                    if ($name === 'pluck') {
                        return new class (DB::$pluck) {
                            public function __construct(private array $values)
                            {
                            }

                            public function all(): array
                            {
                                return $this->values;
                            }
                        };
                    }
                    return $this;
                }
            };
        }
    }

    class Mail
    {
        public static array $sent = [];
        public static ?\Throwable $failure = null;

        public static function send($mailable): void
        {
            if (self::$failure !== null) {
                throw self::$failure;
            }
            self::$sent[] = $mailable;
        }
    }
}

namespace PKP\db {
    class DAORegistry
    {
        public static array $daos = [];

        public static function getDAO($name)
        {
            if (!isset(self::$daos[$name])) {
                throw new \RuntimeException('no DAO ' . $name);
            }
            return self::$daos[$name];
        }
    }
}

namespace PKP\security {
    class Role
    {
        public const ROLE_ID_MANAGER = 16;
        public const ROLE_ID_SITE_ADMIN = 1;
        public const ROLE_ID_SUB_EDITOR = 17;
        public const ROLE_ID_AUTHOR = 65536;
        public const ROLE_ID_REVIEWER = 4096;
        public const ROLE_ID_ASSISTANT = 4097;
        public const ROLE_ID_READER = 1048576;
    }
}

namespace PKP\security\authorization {
    class ContextAccessPolicy
    {
        public function __construct(public $request, public $roleAssignments)
        {
        }
    }
}

namespace PKP\context {
    class Context
    {
        public function __construct(
            public int $id = 1,
            public string $path = 'journal',
            public string $primaryLocale = 'en',
            public array $data = ['contactEmail' => 'office@journal.example', 'contactName' => 'Journal Office'],
        ) {
        }

        public function getId()
        {
            return $this->id;
        }

        public function getPath()
        {
            return $this->path;
        }

        public function getPrimaryLocale()
        {
            return $this->primaryLocale;
        }

        public function getData($key)
        {
            return $this->data[$key] ?? null;
        }
    }
}

namespace APP\submission {
    class Submission
    {
        public function __construct(public int $id = 42, public int $contextId = 1, public ?object $publication = null)
        {
        }

        public function getId()
        {
            return $this->id;
        }

        public function getData($key)
        {
            return $key === 'contextId' ? $this->contextId : null;
        }

        public function getCurrentPublication()
        {
            return $this->publication;
        }
    }
}

namespace PKP\mail\traits {
    trait Configurable
    {
    }

    trait Recipient
    {
    }
}

namespace PKP\mail {
    /** Records what CommentMailer sets; the real one extends Laravel's Mailable. */
    class Mailable
    {
        public const GROUP_PRODUCTION = 'production';
        public const FROM_SYSTEM = -1;

        public array $constructedWith;
        public array $viewData = [];
        public ?string $locale = null;
        public array $fromAddress = [];
        public array $to = [];
        public ?string $recipientLocale = null;
        public ?string $subject = null;
        public ?string $body = null;

        public function __construct(array $variables = [])
        {
            $this->constructedWith = $variables;
        }

        public function addData(array $data)
        {
            $this->viewData = array_merge($this->viewData, $data);
            return $this;
        }

        public function setLocale($locale)
        {
            $this->locale = $locale;
            return $this;
        }

        public function from($address, $name = null)
        {
            $this->fromAddress = [$address, $name];
            return $this;
        }

        public function recipients(array $recipients, ?string $locale = null)
        {
            $this->to = $recipients;
            $this->recipientLocale = $locale;
            return $this;
        }

        public function subject($subject)
        {
            $this->subject = $subject;
            return $this;
        }

        public function body(string $body)
        {
            $this->body = $body;
            return $this;
        }

        public static function getDataDescriptions(): array
        {
            return ['contextName' => 'core'];
        }

        /** Test helper: the static configuration a subclass declares. */
        public static function staticConfig(): array
        {
            return [
                'name' => static::$name,
                'description' => static::$description,
                'emailTemplateKey' => static::$emailTemplateKey,
                'groupIds' => static::$groupIds,
                'fromRoleIds' => static::$fromRoleIds,
                'toRoleIds' => static::$toRoleIds,
            ];
        }
    }
}

namespace PKP\plugins {
    class Hook
    {
        public const CONTINUE = false;
        public const ABORT = true;

        public static array $added = [];

        public static function add($name, $callback)
        {
            self::$added[] = [$name, $callback];
        }
    }

    /** Settings in memory; getRequest() answers $request. */
    class GenericPlugin
    {
        public array $settings = [];
        public array $updated = [];
        public $request = null;

        public function getSetting($contextId, $name)
        {
            return $this->settings[$contextId][$name] ?? null;
        }

        public function updateSetting($contextId, $name, $value, $type = null)
        {
            $this->updated[] = [$contextId, $name, $value];
            $this->settings[$contextId][$name] = $value;
        }

        public function getRequest()
        {
            return $this->request;
        }

        public function getPluginPath()
        {
            return 'plugins/generic/xmlEditor';
        }

        public function getTemplateResource($template = null, $inCore = false)
        {
            return 'plugins-generic-xmlEditor:templates/' . $template;
        }

        public function getName()
        {
            return 'xmleditorplugin';
        }
    }
}

namespace APP\handler {
    class Handler
    {
        public array $roleAssignments = [];
        public array $policies = [];
        public int $setupTemplateCalls = 0;

        public function __construct()
        {
        }

        public function addRoleAssignment($roleIds, $operations)
        {
            $this->roleAssignments[] = [$roleIds, $operations];
        }

        public function addPolicy($policy, $addToTop = false)
        {
            $this->policies[] = $policy;
        }

        public function authorize($request, &$args, $roleAssignments)
        {
            return true;
        }

        public function setupTemplate($request)
        {
            $this->setupTemplateCalls++;
        }
    }
}

namespace APP\notification {
    class NotificationManager
    {
        public static array $created = [];

        public function createTrivialNotification($userId, $notificationType, $params = [])
        {
            self::$created[] = [$userId, $notificationType, $params];
        }
    }
}

namespace PKP\notification {
    class PKPNotification
    {
        public const NOTIFICATION_TYPE_SUCCESS = 0x0000001;
    }
}

namespace APP\template {
    class TemplateManager
    {
        public static ?self $instance = null;

        public array $assigned = [];
        public array $styleSheets = [];
        public array $displayed = [];

        public static function getManager($request = null)
        {
            return self::$instance ??= new self();
        }

        public function addStyleSheet($name, $style, $args = [])
        {
            $this->styleSheets[] = [$name, $style, $args];
        }

        public function assign($vars, $value = null)
        {
            $this->assigned = array_merge($this->assigned, is_array($vars) ? $vars : [$vars => $value]);
        }

        public function display($template)
        {
            $this->displayed[] = $template;
        }
    }
}

namespace PKP\form\validation {
    class FormValidatorPost
    {
        public function __construct(public $form)
        {
        }
    }

    class FormValidatorCSRF
    {
        public function __construct(public $form)
        {
        }
    }
}

namespace PKP\form {
    /** The Form API SettingsForm uses: data, errors, checks. */
    class Form
    {
        public static bool $parentValid = true;

        public array $_data = [];
        public array $errors = [];
        public array $errorFields = [];
        public array $checks = [];
        public array $userVars = [];
        public int $executed = 0;

        public function __construct($template = null)
        {
        }

        public function addCheck($check)
        {
            $this->checks[] = $check;
        }

        public function getData($key)
        {
            return $this->_data[$key] ?? null;
        }

        public function setData($key, $value = null)
        {
            $this->_data[$key] = $value;
        }

        public function addError($field, $message)
        {
            $this->errors[$field] = $message;
        }

        public function addErrorField($field)
        {
            $this->errorFields[] = $field;
        }

        public function readUserVars($vars)
        {
            foreach ($vars as $var) {
                $this->_data[$var] = $this->userVars[$var] ?? null;
            }
        }

        public function validate($callHooks = true)
        {
            return self::$parentValid;
        }

        public function execute(...$functionArgs)
        {
            $this->executed++;
        }

        public function fetch($request, $template = null, $display = false)
        {
            return 'form html';
        }
    }
}
