<?php

/**
 * classes/PubreadyCommentsService.inc.php
 *
 * The OJS side of the pubReady comments feature: reads the plugin settings,
 * authorises the logged-in user on a submission (BEFORE any pubReady call)
 * and builds the signed client on OJS's own Guzzle client.
 *
 * The pure rules live in PubreadyCommentsAccess / PubreadyCommentsSettings;
 * this class only gathers what OJS knows.
 */
import('plugins.generic.xmlEditor.classes.PubreadyRequestSigner');
import('plugins.generic.xmlEditor.classes.PubreadyCommentsClient');
import('plugins.generic.xmlEditor.classes.PubreadyCommentsAccess');
import('plugins.generic.xmlEditor.classes.PubreadyCommentsSettings');

class PubreadyCommentsService
{
    /** The dashboard count must not hold the OJS page up for long. */
    public const ENTRY_TIMEOUT_SECONDS = 2;

    private $plugin;

    public function __construct($plugin)
    {
        $this->plugin = $plugin;
    }

    /**
     * @return array|null {baseUrl, journalId, secret}; null = the feature is off
     */
    public function config($contextId)
    {
        return PubreadyCommentsSettings::activeConfig(
            $this->plugin->getSetting((int) $contextId, 'pubreadyBaseUrl'),
            $this->plugin->getSetting((int) $contextId, 'pubreadyJournalId'),
            $this->plugin->getSetting((int) $contextId, 'pubreadyCommentsSecret')
        );
    }

    /**
     * May the current user see and answer pubReady comments on this
     * submission? Missing and foreign submissions are the same 404.
     *
     * @return array {status: 200, submission, actor} or {status: 401|403|404}
     */
    public function authorise($request, $submissionId)
    {
        $context = $request->getContext();
        $user = $request->getUser();
        if (!$context) {
            return ['status' => 404];
        }
        if (!$user) {
            return ['status' => 401];
        }
        $submission = $submissionId ? Services::get('submission')->get((int) $submissionId) : null;
        if (!$submission || (int) $submission->getData('contextId') !== (int) $context->getId()) {
            return ['status' => 404];
        }

        $roleDao = DAORegistry::getDAO('RoleDAO'); /* @var $roleDao RoleDAO */
        $contextRoles = [];
        foreach ($roleDao->getByUserId((int) $user->getId(), (int) $context->getId()) as $role) {
            $contextRoles[] = (int) $role->getRoleId();
        }

        $stageRoles = [];
        $stageAssignmentDao = DAORegistry::getDAO('StageAssignmentDAO'); /* @var $stageAssignmentDao StageAssignmentDAO */
        $userGroupDao = DAORegistry::getDAO('UserGroupDAO'); /* @var $userGroupDao UserGroupDAO */
        $assignments = $stageAssignmentDao->getBySubmissionAndUserIdAndStageId((int) $submission->getId(), (int) $user->getId());
        while ($assignment = $assignments->next()) {
            $userGroup = $userGroupDao->getById($assignment->getUserGroupId(), (int) $context->getId());
            if ($userGroup) {
                $stageRoles[] = (int) $userGroup->getRoleId();
            }
        }

        $role = PubreadyCommentsAccess::roleFor(
            $contextRoles,
            $stageRoles,
            $roleDao->userHasRole(CONTEXT_SITE, (int) $user->getId(), ROLE_ID_SITE_ADMIN)
        );
        $actor = $role === null ? null : PubreadyCommentsAccess::actor(
            (int) $user->getId(),
            $user->getFullName(),
            $user->getUsername(),
            $role
        );
        if ($actor === null) {
            return ['status' => 403];
        }
        return ['status' => 200, 'submission' => $submission, 'actor' => $actor];
    }

    /** @param array $config from config() */
    public function client(array $config)
    {
        return new PubreadyCommentsClient(
            Application::get()->getHttpClient(),
            $config['baseUrl'],
            $config['journalId'],
            $config['secret']
        );
    }
}
