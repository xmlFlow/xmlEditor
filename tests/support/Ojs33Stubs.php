<?php

/**
 * The slice of OJS 3.3 the pubReady comments code touches, as small fakes,
 * so the handler, service, hook, form, API route and mailer glue run under
 * plain PHPUnit.
 *
 * These are GLOBAL classes and functions named like core's. Load this file
 * only inside a test that runs in its own process
 * (#[RunTestsInSeparateProcesses]) and only from setUp(), never at file
 * level: PHPUnit loads every test file in the main process.
 *
 * The fakes model what the plugin relies on, not all of OJS. A test against
 * them proves the plugin's own logic; it does not prove OJS behaves the same.
 */

const OJS33_STUB_PLUGIN_DIR = __DIR__ . '/../..';

foreach ([
    'ROLE_ID_SITE_ADMIN' => 0x00000001,
    'ROLE_ID_MANAGER' => 0x00000010,
    'ROLE_ID_SUB_EDITOR' => 0x00000011,
    'ROLE_ID_ASSISTANT' => 0x00001001,
    'ROLE_ID_REVIEWER' => 0x00001000,
    'ROLE_ID_AUTHOR' => 0x00010000,
    'ROLE_ID_READER' => 0x00100000,
    'CONTEXT_SITE' => 0,
    'ROUTE_PAGE' => 'page',
    'ASSOC_TYPE_USER_ROLES' => 0x0000101,
] as $name => $value) {
    if (!defined($name)) {
        define($name, $value);
    }
}

/** Thrown by the fake fatalError(): core's ends the request. */
class OjsStubFatal extends \RuntimeException
{
}

/** Shared state of the fakes; reset by every test. */
class OjsStub
{
    public static $services = [];
    public static $daos = [];
    public static $request;
    public static $httpClient;
    public static $plugin;
    public static $translations = [];
    /** @var string[] what the fakes were asked to do, in order */
    public static $events = [];
    /** @var array[] every SubmissionMailTemplate built */
    public static $mails = [];
    /** Mail fake behaviour: enabled, body, send (bool|Throwable) */
    public static $mailBehaviour = [];
    /** @var array[] locale files registered through AppLocale */
    public static $localeFiles = [];

    public static function reset(): void
    {
        self::$services = [];
        self::$daos = [];
        self::$request = null;
        self::$httpClient = null;
        self::$plugin = null;
        self::$translations = [];
        self::$events = [];
        self::$mails = [];
        self::$mailBehaviour = ['enabled' => true, 'body' => 'Body {$commentsUrl}', 'send' => true];
        self::$localeFiles = [];
        TemplateManager::$instance = null;
    }
}

/**
 * import('plugins.generic.xmlEditor.classes.X') loads the plugin's own file;
 * core paths are satisfied by the fakes below. A class that already exists
 * (a fake standing in for it) is not loaded again.
 */
function import($path)
{
    $prefix = 'plugins.generic.xmlEditor.';
    if (strncmp($path, $prefix, strlen($prefix)) !== 0) {
        return;
    }
    $class = substr($path, strrpos($path, '.') + 1);
    if (class_exists($class, false)) {
        return;
    }
    require_once OJS33_STUB_PLUGIN_DIR . '/' . str_replace('.', '/', substr($path, strlen($prefix))) . '.inc.php';
}

function __($key, $params = [])
{
    $text = array_key_exists($key, OjsStub::$translations) ? OjsStub::$translations[$key] : $key;
    foreach ((array) $params as $name => $value) {
        $text = str_replace('{$' . $name . '}', (string) $value, $text);
    }
    return $text;
}

function fatalError($message)
{
    OjsStub::$events[] = 'fatalError:' . $message;
    throw new OjsStubFatal($message);
}

class Services
{
    public static function get($name)
    {
        return OjsStub::$services[$name];
    }
}

class DAORegistry
{
    public static function getDAO($name)
    {
        if (!isset(OjsStub::$daos[$name])) {
            throw new \LogicException('No fake DAO ' . $name);
        }
        return OjsStub::$daos[$name];
    }
}

class Application
{
    private static $instance;

    public static function get()
    {
        return self::$instance ?: (self::$instance = new self());
    }

    public static function getContextDAO()
    {
        return DAORegistry::getDAO('JournalDAO');
    }

    public function getRequest()
    {
        return OjsStub::$request;
    }

    public function getHttpClient()
    {
        return OjsStub::$httpClient;
    }
}

class Validation
{
    public static function redirectLogin()
    {
        OjsStub::$events[] = 'redirectLogin';
    }
}

class AppLocale
{
    public static function registerLocaleFile($locale, $file)
    {
        OjsStub::$localeFiles[] = [$locale, $file];
    }
}

class HookRegistry
{
    public static $hooks = [];

    public static function register($name, $callback)
    {
        self::$hooks[] = [$name, $callback];
    }
}

class PluginRegistry
{
    public static function getPlugin($category, $name)
    {
        return OjsStub::$plugin;
    }
}

class TemplateManager
{
    public static $instance;
    public $assigned = [];
    public $styleSheets = [];
    public $displayed = [];

    public static function getManager($request = null)
    {
        return self::$instance ?: (self::$instance = new self());
    }

    public function assign($name, $value = null)
    {
        if (is_array($name)) {
            $this->assigned = array_merge($this->assigned, $name);
        } else {
            $this->assigned[$name] = $value;
        }
    }

    public function addStyleSheet($name, $url, $args = [])
    {
        $this->styleSheets[$name] = [$url, $args];
    }

    public $scripts = [];

    public function addJavaScript($name, $url, $args = [])
    {
        $this->scripts[$name] = [$url, $args];
    }

    public function display($template)
    {
        $this->displayed[] = $template;
        OjsStub::$events[] = 'display:' . $template;
    }
}

/** lib/pkp/classes/handler/PKPHandler, as far as the comments handler uses it. */
class Handler
{
    public $roleAssignments = [];
    public $policies = [];

    public function __construct()
    {
    }

    public function addRoleAssignment($roleIds, $operations)
    {
        $this->roleAssignments[] = [$roleIds, $operations];
    }

    public function addPolicy($policy)
    {
        $this->policies[] = $policy;
    }

    public function authorize($request, &$args, $roleAssignments)
    {
        return true;
    }

    public function setupTemplate($request)
    {
    }
}

class ContextAccessPolicy
{
    public $roleAssignments;

    public function __construct($request, $roleAssignments)
    {
        $this->roleAssignments = $roleAssignments;
    }
}

/** lib/pkp/classes/plugins/Plugin + GenericPlugin: settings in memory. */
class GenericPlugin
{
    /** @var array<int, array<string, mixed>> contextId => name => value */
    public $settings = [];
    public $updated = [];

    public function register($category, $path, $mainContextId = null)
    {
        return true;
    }

    public function getSetting($contextId, $name)
    {
        return isset($this->settings[$contextId][$name]) ? $this->settings[$contextId][$name] : null;
    }

    public function updateSetting($contextId, $name, $value, $type = null)
    {
        $this->settings[$contextId][$name] = $value;
        $this->updated[] = [$contextId, $name, $value];
    }

    public function getPluginPath()
    {
        return 'plugins/generic/xmlEditor';
    }

    public function getName()
    {
        return 'xmleditorplugin';
    }

    public function getTemplateResource($template)
    {
        return 'plugins-generic-xmlEditor:templates/' . $template;
    }

    public function getEnabled($contextId = null)
    {
        return true;
    }
}

/** lib/pkp/classes/form/Form, as far as SettingsForm uses it. */
class Form
{
    public $_data = [];
    public $_errors = [];
    public $errorFields = [];
    public $checks = [];
    public $template;
    public $fetched = 0;
    public $executed = 0;

    public function __construct($template = null)
    {
        $this->template = $template;
    }

    public function addCheck($check)
    {
        $this->checks[] = get_class($check);
    }

    public function getData($key)
    {
        return array_key_exists($key, $this->_data) ? $this->_data[$key] : null;
    }

    public function setData($key, $value = null)
    {
        $this->_data[$key] = $value;
    }

    public function readUserVars($vars)
    {
        foreach ($vars as $var) {
            $this->_data[$var] = OjsStub::$request->getUserVar($var);
        }
    }

    public function addError($field, $message)
    {
        $this->_errors[$field] = $message;
    }

    public function addErrorField($field)
    {
        $this->errorFields[] = $field;
    }

    public function validate($callHooks = true)
    {
        return $this->_errors === [];
    }

    public function fetch($request, $template = null, $display = false)
    {
        $this->fetched++;
        return 'form';
    }

    public function execute(...$functionArgs)
    {
        $this->executed++;
    }
}

class FormValidatorPost
{
    public function __construct($form)
    {
    }
}

class FormValidatorCSRF
{
    public function __construct($form)
    {
    }
}

/** lib/pkp/classes/handler/APIHandler, as far as commentNotice() uses it. */
class APIHandler
{
    protected $_handlerPath = '';
    protected $_endpoints = [];
    public $userRoles = [];

    public function __construct()
    {
    }

    public function getEndpointPattern()
    {
        return '/{contextPath}/api/{version}/' . $this->_handlerPath;
    }

    public function getRequest()
    {
        return OjsStub::$request;
    }

    public function getAuthorizedContextObject($assocType)
    {
        return $assocType === ASSOC_TYPE_USER_ROLES ? $this->userRoles : null;
    }

    public function getEndpoints()
    {
        return $this->_endpoints;
    }
}

/** lib/pkp/classes/mail/SubmissionMailTemplate: records, sends nothing. */
class SubmissionMailTemplate
{
    public $record;

    public function __construct($submission, $emailKey = null, $locale = null, $context = null, $includeSignature = true)
    {
        OjsStub::$mails[] = [
            'key' => $emailKey,
            'locale' => $locale,
            'contextId' => $context ? $context->getId() : null,
            'submissionId' => $submission->getId(),
            'from' => null,
            'eventType' => null,
            'recipients' => [],
            'params' => [],
            'sentWith' => null,
        ];
        $this->record = count(OjsStub::$mails) - 1;
    }

    public function isEnabled()
    {
        return OjsStub::$mailBehaviour['enabled'];
    }

    public function getBody()
    {
        return OjsStub::$mailBehaviour['body'];
    }

    public function setFrom($email, $name = null)
    {
        OjsStub::$mails[$this->record]['from'] = [$email, $name];
    }

    public function setEventType($eventType)
    {
        OjsStub::$mails[$this->record]['eventType'] = $eventType;
    }

    public function addRecipient($email, $name = '')
    {
        OjsStub::$mails[$this->record]['recipients'][] = [$email, $name];
    }

    public function assignParams($params = [])
    {
        OjsStub::$mails[$this->record]['params'] = $params;
    }

    public function send($request = null)
    {
        $send = OjsStub::$mailBehaviour['send'];
        if ($send instanceof \Throwable) {
            throw $send;
        }
        OjsStub::$mails[$this->record]['sentWith'] = $request;
        return $send;
    }
}

// --- data objects and DAOs --------------------------------------------------

class FakeOjsContext
{
    private $id;
    private $path;
    private $data;

    public function __construct($id, $path = 'j', array $data = [])
    {
        $this->id = $id;
        $this->path = $path;
        $this->data = $data + ['primaryLocale' => 'en_US'];
    }

    public function getId()
    {
        return $this->id;
    }

    public function getPath()
    {
        return $this->path;
    }

    public function getData($key)
    {
        return isset($this->data[$key]) ? $this->data[$key] : null;
    }

    public function getPrimaryLocale()
    {
        return $this->data['primaryLocale'];
    }
}

class FakeOjsUser
{
    private $id;
    private $fullName;
    private $username;
    private $email;
    private $disabled;

    public function __construct($id, $fullName, $username = 'user', $email = 'user@example.org', $disabled = false)
    {
        $this->id = $id;
        $this->fullName = $fullName;
        $this->username = $username;
        $this->email = $email;
        $this->disabled = $disabled;
    }

    public function getId()
    {
        return $this->id;
    }

    public function getFullName()
    {
        return $this->fullName;
    }

    public function getUsername()
    {
        return $this->username;
    }

    public function getEmail()
    {
        return $this->email;
    }

    public function getDisabled()
    {
        return $this->disabled;
    }
}

class FakeOjsSubmission
{
    private $id;
    private $contextId;
    private $title;

    public function __construct($id, $contextId, $title = 'A title')
    {
        $this->id = $id;
        $this->contextId = $contextId;
        $this->title = $title;
    }

    public function getId()
    {
        return $this->id;
    }

    public function getData($key)
    {
        return $key === 'contextId' ? $this->contextId : null;
    }

    public function getLocalizedTitle()
    {
        return $this->title;
    }
}

class FakeOjsSubmissionService
{
    /** @var array<int, FakeOjsSubmission> */
    public $submissions = [];
    public $asked = [];

    public function get($id)
    {
        $this->asked[] = $id;
        return isset($this->submissions[$id]) ? $this->submissions[$id] : null;
    }
}

/** DAOResultFactory: next() until null. */
class FakeOjsIterator
{
    private $items;

    public function __construct(array $items)
    {
        $this->items = array_values($items);
    }

    public function next()
    {
        return array_shift($this->items);
    }
}

class FakeOjsRole
{
    private $roleId;

    public function __construct($roleId)
    {
        $this->roleId = $roleId;
    }

    public function getRoleId()
    {
        return $this->roleId;
    }
}

class FakeOjsStageAssignment
{
    public $submissionId;
    public $userId;
    public $userGroupId;

    public function __construct($submissionId, $userId, $userGroupId)
    {
        $this->submissionId = $submissionId;
        $this->userId = $userId;
        $this->userGroupId = $userGroupId;
    }

    public function getUserGroupId()
    {
        return $this->userGroupId;
    }

    public function getUserId()
    {
        return $this->userId;
    }
}

class FakeOjsRoleDAO
{
    /** @var array<string, int[]> "userId:contextId" => role ids */
    public $roles = [];
    /** @var int[] site admin user ids */
    public $siteAdmins = [];

    public function getByUserId($userId, $contextId = null)
    {
        $ids = isset($this->roles[$userId . ':' . $contextId]) ? $this->roles[$userId . ':' . $contextId] : [];
        return array_map(function ($id) {
            return new FakeOjsRole($id);
        }, $ids);
    }

    public function userHasRole($contextId, $userId, $roleId)
    {
        return $contextId === CONTEXT_SITE && $roleId === ROLE_ID_SITE_ADMIN && in_array($userId, $this->siteAdmins, true);
    }
}

/** User groups: id => [contextId, roleId]. */
class FakeOjsUserGroupDAO
{
    public $groups = [];

    public function getById($id, $contextId = null)
    {
        if (!isset($this->groups[$id]) || ($contextId !== null && $this->groups[$id][0] !== $contextId)) {
            return null;
        }
        $roleId = $this->groups[$id][1];
        return new class($roleId) {
            private $roleId;

            public function __construct($roleId)
            {
                $this->roleId = $roleId;
            }

            public function getRoleId()
            {
                return $this->roleId;
            }
        };
    }
}

class FakeOjsStageAssignmentDAO
{
    /** @var FakeOjsStageAssignment[] */
    public $assignments = [];
    /** @var FakeOjsUserGroupDAO used to read a group's role for getBySubmissionAndRoleId */
    public $userGroups;

    public function getBySubmissionAndUserIdAndStageId($submissionId, $userId, $stageId = null)
    {
        return new FakeOjsIterator(array_filter($this->assignments, function ($a) use ($submissionId, $userId) {
            return $a->submissionId === (int) $submissionId && $a->userId === (int) $userId;
        }));
    }

    public function getBySubmissionAndRoleId($submissionId, $roleId, $stageId = null, $userId = null)
    {
        $groups = $this->userGroups;
        return new FakeOjsIterator(array_filter($this->assignments, function ($a) use ($submissionId, $roleId, $groups) {
            return $a->submissionId === (int) $submissionId
                && isset($groups->groups[$a->userGroupId]) && $groups->groups[$a->userGroupId][1] === $roleId;
        }));
    }
}

class FakeOjsUserDAO
{
    public $users = [];

    public function getById($id)
    {
        return isset($this->users[$id]) ? $this->users[$id] : null;
    }
}

class FakeOjsContextDAO
{
    public $contexts = [];

    public function getById($id)
    {
        return isset($this->contexts[$id]) ? $this->contexts[$id] : null;
    }
}

class FakeOjsEmailTemplateDAO
{
    public $installed = [];
    public $installCalls = [];

    public function defaultTemplateIsInstalled($key)
    {
        return in_array($key, $this->installed, true);
    }

    public function installEmailTemplates($templatesFile, $locales = [], $returnSql = false, $emailKey = null, $skipExisting = false)
    {
        $this->installCalls[] = [$templatesFile, $locales, $returnSql, $emailKey, $skipExisting];
        $this->installed[] = $emailKey;
    }
}

class FakeOjsDispatcher
{
    public function handle404()
    {
        OjsStub::$events[] = 'handle404';
    }

    public function url($request, $route, $contextPath = null, $page = null, $op = null, $path = null)
    {
        return 'https://ojs.example/index.php/' . $contextPath . '/' . $page . '/' . $op . '/' . implode('/', (array) $path);
    }
}

class FakeOjsRequest
{
    public $context;
    public $user;
    public $post = false;
    public $csrf = true;
    public $userVars = [];
    public $redirectedTo;
    public $page = 'authorDashboard';
    public $args = [];
    private $dispatcher;

    public function __construct($context, $user)
    {
        $this->context = $context;
        $this->user = $user;
        $this->dispatcher = new FakeOjsDispatcher();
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
        return isset($this->userVars[$key]) ? $this->userVars[$key] : null;
    }

    public function redirectUrl($url)
    {
        $this->redirectedTo = $url;
        OjsStub::$events[] = 'redirect:' . $url;
    }

    public function url($context = null, $page = null, $op = null, $path = null, $params = null, $anchor = null)
    {
        $contextPath = $this->context ? $this->context->getPath() : 'index';
        return 'https://ojs.example/index.php/' . $contextPath . '/' . $page . '/' . $op . '/' . implode('/', (array) $path)
            . ($params ? '?' . http_build_query($params) : '')
            // As PKPPageRouter::url() cleans it.
            . (empty($anchor) ? '' : '#' . preg_replace('/[^a-zA-Z0-9\-\_\/\.\~]/', '', $anchor));
    }

    public function getBaseUrl()
    {
        return 'https://ojs.example';
    }

    public function getDispatcher()
    {
        return $this->dispatcher;
    }

    public function getRequestedPage()
    {
        return $this->page;
    }

    public function getRequestedArgs()
    {
        return $this->args;
    }
}

/** OJS's Guzzle client: records requests, answers with $next. */
class FakeOjsHttpClient
{
    public $calls = [];
    /** @var mixed a response, a Throwable, or a callable($method, $url, $options) */
    public $next;

    public function request($method, $url, array $options = [])
    {
        $this->calls[] = ['method' => $method, 'url' => $url, 'options' => $options];
        OjsStub::$events[] = 'pubready:' . $method . ' ' . parse_url($url, PHP_URL_PATH);
        $next = is_callable($this->next) ? call_user_func($this->next, $method, $url, $options) : $this->next;
        if ($next instanceof \Throwable) {
            throw $next;
        }
        return $next;
    }
}

class FakeOjsHttpResponse
{
    private $status;
    private $body;

    public function __construct($status, $body)
    {
        $this->status = $status;
        $this->body = $body;
    }

    public function getStatusCode()
    {
        return $this->status;
    }

    public function getBody()
    {
        return $this->body;
    }
}

/** Slim request/response, as far as commentNotice() uses them. */
class FakeSlimRequest
{
    private $body;

    public function __construct($body)
    {
        $this->body = $body;
    }

    public function getParsedBody()
    {
        return $this->body;
    }
}

class FakeSlimResponse
{
    public $json;
    public $status;

    public function withJson($data, $status = null)
    {
        $copy = clone $this;
        $copy->json = $data;
        $copy->status = $status;
        return $copy;
    }
}
