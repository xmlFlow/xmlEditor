<?php

require_once __DIR__ . '/Ojs33Stubs.php';

/**
 * One journal with its people, for the tests that run the comments code on
 * the OJS 3.3 fakes. Needs Ojs33Stubs.php, so it is loaded from setUp() of a
 * test that runs in its own process.
 *
 * Journal 1 ("j") holds submissions 42 and 43; journal 2 ("other") holds 99.
 */
class PubreadyCommentsWorld
{
    /** TEST-ONLY secret of the shared vectors. */
    public const SECRET = 'B6cNFdr_OOaR9aBoKOvuitQ2e1anaSg8_CpRm5WnaSQ';
    public const COMMENT_ID = '7f3c2a10-4b5e-4c8d-9a1f-2e6b8d0c4a11';

    // Users
    public const AUTHOR = 17;            // author assigned to 42
    public const OTHER_AUTHOR = 18;      // author assigned to 43 only
    public const SECTION_EDITOR = 20;    // section editor assigned to 42
    public const UNASSIGNED_EDITOR = 21; // section editor of the journal, not on 42
    public const MANAGER = 22;           // journal manager, no assignment
    public const SITE_ADMIN = 23;        // site admin, no journal role
    public const REVIEWER = 24;          // reviewer assigned to 42
    public const ASSISTANT = 25;         // assistant assigned to 42
    public const READER = 26;            // reader of the journal
    public const OTHER_MANAGER = 27;     // manager of journal 2 only
    public const CO_AUTHOR = 28;         // second author on 42, disabled account
    public const NAMELESS = 29;          // author on 42 with no name and no username

    /** @var GenericPlugin */
    public $plugin;
    /** @var FakeOjsContext */
    public $journal;
    /** @var FakeOjsContext */
    public $otherJournal;
    /** @var FakeOjsSubmissionService */
    public $submissions;
    /** @var FakeOjsRoleDAO */
    public $roles;
    /** @var FakeOjsUserGroupDAO */
    public $groups;
    /** @var FakeOjsStageAssignmentDAO */
    public $stages;
    /** @var FakeOjsUserDAO */
    public $users;
    /** @var FakeOjsEmailTemplateDAO */
    public $emailTemplates;
    /** @var FakeOjsHttpClient */
    public $http;

    public static function build($plugin = null): self
    {
        OjsStub::reset();
        $w = new self();

        $w->journal = new FakeOjsContext(1, 'j', ['contactEmail' => 'office@journal.example', 'contactName' => 'Journal Office']);
        $w->otherJournal = new FakeOjsContext(2, 'other');

        $w->plugin = $plugin ?: new GenericPlugin();
        $w->configure();
        OjsStub::$plugin = $w->plugin;

        $w->submissions = new FakeOjsSubmissionService();
        $w->submissions->submissions = [
            42 => new FakeOjsSubmission(42, 1, 'Cells & <b>tissues</b>'),
            43 => new FakeOjsSubmission(43, 1),
            99 => new FakeOjsSubmission(99, 2),
        ];
        OjsStub::$services['submission'] = $w->submissions;

        $w->groups = new FakeOjsUserGroupDAO();
        $w->groups->groups = [
            3 => [1, ROLE_ID_MANAGER],
            5 => [1, ROLE_ID_SUB_EDITOR],
            6 => [1, ROLE_ID_ASSISTANT],
            14 => [1, ROLE_ID_AUTHOR],
            16 => [1, ROLE_ID_REVIEWER],
            30 => [2, ROLE_ID_MANAGER],
        ];

        $w->stages = new FakeOjsStageAssignmentDAO();
        $w->stages->userGroups = $w->groups;
        $w->stages->assignments = [
            new FakeOjsStageAssignment(42, self::AUTHOR, 14),
            new FakeOjsStageAssignment(43, self::OTHER_AUTHOR, 14),
            new FakeOjsStageAssignment(42, self::SECTION_EDITOR, 5),
            new FakeOjsStageAssignment(42, self::REVIEWER, 16),
            new FakeOjsStageAssignment(42, self::ASSISTANT, 6),
            new FakeOjsStageAssignment(42, self::CO_AUTHOR, 14),
            new FakeOjsStageAssignment(42, self::NAMELESS, 14),
        ];

        $w->roles = new FakeOjsRoleDAO();
        $w->roles->roles = [
            self::AUTHOR . ':1' => [ROLE_ID_AUTHOR],
            self::OTHER_AUTHOR . ':1' => [ROLE_ID_AUTHOR],
            self::SECTION_EDITOR . ':1' => [ROLE_ID_SUB_EDITOR],
            self::UNASSIGNED_EDITOR . ':1' => [ROLE_ID_SUB_EDITOR],
            self::MANAGER . ':1' => [ROLE_ID_MANAGER],
            self::REVIEWER . ':1' => [ROLE_ID_REVIEWER],
            self::ASSISTANT . ':1' => [ROLE_ID_ASSISTANT],
            self::READER . ':1' => [ROLE_ID_READER],
            self::OTHER_MANAGER . ':2' => [ROLE_ID_MANAGER],
            self::CO_AUTHOR . ':1' => [ROLE_ID_AUTHOR],
            self::NAMELESS . ':1' => [ROLE_ID_AUTHOR],
        ];
        $w->roles->siteAdmins = [self::SITE_ADMIN];

        $w->users = new FakeOjsUserDAO();
        $w->users->users = [
            self::AUTHOR => new FakeOjsUser(self::AUTHOR, 'Jana <Novak>', 'jnovak', 'jana@example.org'),
            self::OTHER_AUTHOR => new FakeOjsUser(self::OTHER_AUTHOR, 'Otto Other', 'otto', 'otto@example.org'),
            self::SECTION_EDITOR => new FakeOjsUser(self::SECTION_EDITOR, 'Sara Section', 'sara', 'sara@example.org'),
            self::UNASSIGNED_EDITOR => new FakeOjsUser(self::UNASSIGNED_EDITOR, 'Uli Unassigned', 'uli', 'uli@example.org'),
            self::MANAGER => new FakeOjsUser(self::MANAGER, 'Mia Manager', 'mia', 'mia@example.org'),
            self::SITE_ADMIN => new FakeOjsUser(self::SITE_ADMIN, 'Ada Admin', 'ada', 'ada@example.org'),
            self::REVIEWER => new FakeOjsUser(self::REVIEWER, 'Rita Reviewer', 'rita', 'rita@example.org'),
            self::ASSISTANT => new FakeOjsUser(self::ASSISTANT, 'Asa Assistant', 'asa', 'asa@example.org'),
            self::READER => new FakeOjsUser(self::READER, 'Rolf Reader', 'rolf', 'rolf@example.org'),
            self::OTHER_MANAGER => new FakeOjsUser(self::OTHER_MANAGER, 'Olga Other', 'olga', 'olga@example.org'),
            self::CO_AUTHOR => new FakeOjsUser(self::CO_AUTHOR, 'Carl Co', 'carl', 'carl@example.org', true),
            self::NAMELESS => new FakeOjsUser(self::NAMELESS, '', '', 'nameless@example.org'),
        ];

        $w->emailTemplates = new FakeOjsEmailTemplateDAO();
        $w->emailTemplates->installed = ['XMLEDITOR_COMMENTS_SHARED', 'XMLEDITOR_COMMENTS_AUTHOR_ACTION'];

        $contexts = new FakeOjsContextDAO();
        $contexts->contexts = [1 => $w->journal, 2 => $w->otherJournal];

        OjsStub::$daos = [
            'RoleDAO' => $w->roles,
            'UserGroupDAO' => $w->groups,
            'StageAssignmentDAO' => $w->stages,
            'UserDAO' => $w->users,
            'EmailTemplateDAO' => $w->emailTemplates,
            'JournalDAO' => $contexts,
        ];

        $w->http = new FakeOjsHttpClient();
        $w->http->next = self::listAnswer();
        OjsStub::$httpClient = $w->http;

        $w->signIn(self::AUTHOR);
        return $w;
    }

    /** The three pubReady settings of journal 1; null = leave unset. */
    public function configure($baseUrl = 'https://www.pubready.app', $journalId = 'jrnl-test-0001', $secret = self::SECRET): void
    {
        $this->plugin->settings[1] = [
            'pubreadyBaseUrl' => $baseUrl,
            'pubreadyJournalId' => $journalId,
            'pubreadyCommentsSecret' => $secret,
        ];
    }

    /** @param int|null $userId null = nobody signed in */
    public function signIn($userId, $context = 'journal'): FakeOjsRequest
    {
        $user = $userId === null ? null : $this->users->users[$userId];
        $request = new FakeOjsRequest($context === 'journal' ? $this->journal : $context, $user);
        OjsStub::$request = $request;
        return $request;
    }

    public static function listAnswer(?array $comments = null, $openCount = 1): FakeOjsHttpResponse
    {
        if ($comments === null) {
            $comments = [[
                'id' => self::COMMENT_ID,
                'status' => 'open',
                'quotedText' => 'the passage',
                'sectionId' => 'sec-2',
                'content' => 'Please give the unit.',
                'authorName' => 'Dr. Petra Weber',
                'createdAt' => '2026-12-21T09:30:00.000Z',
                'resolved' => null,
                'replies' => [],
            ]];
        }
        return new FakeOjsHttpResponse(200, json_encode(['submissionId' => 42, 'openCount' => $openCount, 'comments' => $comments]));
    }

    /** pubReady's answer to a reply/resolve/reopen. */
    public static function actionAnswer($notifyEditors, $status = 200): FakeOjsHttpResponse
    {
        return new FakeOjsHttpResponse($status, json_encode(['comment' => ['id' => self::COMMENT_ID], 'notifyEditors' => $notifyEditors]));
    }

    /** pubReady calls made so far, as "METHOD /path". */
    public function pubreadyCalls(): array
    {
        return array_map(function ($c) {
            return $c['method'] . ' ' . parse_url($c['url'], PHP_URL_PATH);
        }, $this->http->calls);
    }
}
