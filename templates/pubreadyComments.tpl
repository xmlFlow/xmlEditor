{**
 * templates/pubreadyComments.tpl
 *
 * Distributed under the GNU GPL v3. For full terms see the file docs/COPYING.
 *
 * The pubReady comments of one submission, with Reply, Resolve and Reopen.
 * Every value from pubReady is escaped; the whole page sits in a v-pre block
 * so text that looks like a Vue expression is shown, never evaluated.
 * Server-rendered: the tabs are links, each form opens in a <details>, so the
 * page works without JavaScript.
 *}
{extends file="layouts/backend.tpl"}

{block name="page"}
<div class="xmlEditorComments" v-pre>
	<a class="xmlEditorComments__back" href="{$pubreadyBackUrl|escape}"><span aria-hidden="true">&larr;</span> {translate key="plugins.generic.xmlEditor.comments.backTo" id=$pubreadySubmissionId|escape}</a>
	<div class="xmlEditorComments__titleRow">
		<h1 class="app__pageHeading">{translate key="plugins.generic.xmlEditor.comments.heading"}</h1>
		<span class="xmlEditorComments__source">{translate key="plugins.generic.xmlEditor.comments.fromPubready"}</span>
	</div>
	{if $pubreadySubmissionTitle}
		<p class="xmlEditorComments__subtitle">{$pubreadySubmissionTitle|escape}</p>
	{/if}

	{if $pubreadyDone === 'reply'}
		<div class="xmlEditorComments__success" role="status"><span class="xmlEditorComments__tick" aria-hidden="true">&#10003;</span> {translate key="plugins.generic.xmlEditor.comments.saved.reply"}</div>
	{elseif $pubreadyDone === 'resolve'}
		<div class="xmlEditorComments__success" role="status"><span class="xmlEditorComments__tick" aria-hidden="true">&#10003;</span> {translate key="plugins.generic.xmlEditor.comments.saved.resolve"}</div>
	{elseif $pubreadyDone === 'reopen'}
		<div class="xmlEditorComments__success" role="status"><span class="xmlEditorComments__tick" aria-hidden="true">&#10003;</span> {translate key="plugins.generic.xmlEditor.comments.saved.reopen"}</div>
	{/if}

	{if $pubreadyMessageKey}
		<div class="xmlEditorComments__error" role="alert">{translate key=$pubreadyMessageKey}</div>
	{/if}

	{if $pubreadyState === 'forbidden'}
		<div class="xmlEditorComments__error" role="alert">{translate key="plugins.generic.xmlEditor.comments.forbidden"}</div>
	{elseif $pubreadyState === 'off'}
		<div class="xmlEditorComments__notice" role="status">{translate key="plugins.generic.xmlEditor.comments.off"}</div>
	{elseif $pubreadyState === 'unavailable'}
		{if !$pubreadyMessageKey}
			<div class="xmlEditorComments__notice" role="status">{translate key="plugins.generic.xmlEditor.comments.unavailable"}</div>
		{/if}
	{elseif !$pubreadyComments}
		<p class="xmlEditorComments__empty">{translate key="plugins.generic.xmlEditor.comments.none"}</p>
	{else}
		{assign var=showOpen value=($pubreadyShow !== 'resolved')}
		<div class="xmlEditorComments__layout">
			<div class="xmlEditorComments__main">
				<nav class="xmlEditorComments__tabs" aria-label="{translate key="plugins.generic.xmlEditor.comments.filter"}">
					<a href="{$pubreadyOpenTabUrl|escape}" class="xmlEditorComments__tab{if $showOpen} xmlEditorComments__tab--current{/if}"{if $showOpen} aria-current="page"{/if}>{translate key="plugins.generic.xmlEditor.comments.status.open"} <span class="xmlEditorComments__tabCount">{$pubreadyOpenTotal|escape}</span></a>
					<a href="{$pubreadyResolvedTabUrl|escape}" class="xmlEditorComments__tab{if !$showOpen} xmlEditorComments__tab--current{/if}"{if !$showOpen} aria-current="page"{/if}>{translate key="plugins.generic.xmlEditor.comments.status.resolved"} <span class="xmlEditorComments__tabCount">{$pubreadyResolvedTotal|escape}</span></a>
				</nav>

				{if $showOpen && !$pubreadyOpenTotal}
					<p class="xmlEditorComments__empty">{translate key="plugins.generic.xmlEditor.comments.empty.open"}</p>
				{elseif !$showOpen && !$pubreadyResolvedTotal}
					<p class="xmlEditorComments__empty">{translate key="plugins.generic.xmlEditor.comments.empty.resolved"}</p>
				{/if}

				{foreach from=$pubreadyComments item=comment}
					{if $comment.isOpen === $showOpen}
					{assign var=keptHere value=($pubreadyKept.commentId === $comment.id)}
					<article id="comment-{$comment.id|escape}" class="xmlEditorComments__comment" aria-labelledby="comment-{$comment.id|escape}-head">
						<h2 id="comment-{$comment.id|escape}-head" class="xmlEditorComments__head">
							<span class="xmlEditorComments__status xmlEditorComments__status--{$comment.status|escape}">{translate key="plugins.generic.xmlEditor.comments.status.`$comment.status`"}</span>
							<span class="xmlEditorComments__number">{translate key="plugins.generic.xmlEditor.comments.number" number=$comment.number|escape total=$pubreadyTotal|escape}</span>
						</h2>

						<div class="xmlEditorComments__body">
							{if $comment.quotedText !== ''}
								<blockquote class="xmlEditorComments__quote">
									<span class="xmlEditorComments__quoteLabel">{translate key="plugins.generic.xmlEditor.comments.quoted"}</span>
									<q>{$comment.quotedText|escape|nl2br}</q>
								</blockquote>
							{/if}

							<div class="xmlEditorComments__entry">
								<span class="xmlEditorComments__avatar" aria-hidden="true">{$comment.initials|escape}</span>
								<div class="xmlEditorComments__entryText">
									<p class="xmlEditorComments__byline"><strong>{$comment.authorName|escape}</strong> <span class="xmlEditorComments__meta">&middot; {translate key="plugins.generic.xmlEditor.comments.role"}{if $comment.createdAtLabel} &middot; {$comment.createdAtLabel|escape}{/if}</span></p>
									<p class="xmlEditorComments__text">{$comment.content|escape|nl2br}</p>
								</div>
							</div>

							{if $comment.replies}
								<ul class="xmlEditorComments__replies" aria-label="{translate key="plugins.generic.xmlEditor.comments.replies"}">
									{foreach from=$comment.replies item=reply}
										<li class="xmlEditorComments__entry xmlEditorComments__entry--reply">
											<span class="xmlEditorComments__avatar xmlEditorComments__avatar--reply" aria-hidden="true">{$reply.initials|escape}</span>
											<div class="xmlEditorComments__entryText">
												<p class="xmlEditorComments__byline"><strong>{$reply.authorName|escape}</strong>{if $reply.createdAtLabel} <span class="xmlEditorComments__meta">&middot; {$reply.createdAtLabel|escape}</span>{/if}{if $reply.via === 'ojs'} <span class="xmlEditorComments__via">{translate key="plugins.generic.xmlEditor.comments.viaOjs"}</span>{/if}</p>
												<p class="xmlEditorComments__text">{$reply.content|escape|nl2br}</p>
											</div>
										</li>
									{/foreach}
								</ul>
							{/if}

							{if $comment.resolved}
								<p class="xmlEditorComments__resolved"><span aria-hidden="true">&#10003;</span>
									{if $comment.resolved.byName}
										{translate key="plugins.generic.xmlEditor.comments.resolvedBy" name=$comment.resolved.byName|escape at=$comment.resolved.atLabel|escape}
									{else}
										{translate key="plugins.generic.xmlEditor.comments.resolvedAt" at=$comment.resolved.atLabel|escape}
									{/if}
									{if $comment.resolved.via === 'ojs'} <span class="xmlEditorComments__via">{translate key="plugins.generic.xmlEditor.comments.viaOjs"}</span>{/if}
								</p>
								{if $comment.resolved.note}
									<p class="xmlEditorComments__resolvedNote">{translate key="plugins.generic.xmlEditor.comments.note"}: {$comment.resolved.note|escape|nl2br}</p>
								{/if}
							{/if}
						</div>

						<div class="xmlEditorComments__actions">
							{if $comment.isOpen}
								<details class="xmlEditorComments__action" name="comment-{$comment.id|escape}-action"{if $keptHere && $pubreadyKept.action === 'reply'} open{/if}>
									<summary class="xmlEditorComments__button xmlEditorComments__button--primary">{translate key="plugins.generic.xmlEditor.comments.reply.open"}</summary>
									<form class="xmlEditorComments__form" method="post" action="{$pubreadyActionUrl|escape}">
										{csrf}
										<input type="hidden" name="action" value="reply">
										<input type="hidden" name="commentId" value="{$comment.id|escape}">
										<label for="reply-{$comment.id|escape}">{translate key="plugins.generic.xmlEditor.comments.reply"}</label>
										<textarea id="reply-{$comment.id|escape}" name="text" rows="3" maxlength="{$pubreadyMaxContent|escape}" placeholder="{translate key="plugins.generic.xmlEditor.comments.reply.placeholder"}" required>{if $keptHere && $pubreadyKept.action === 'reply'}{$pubreadyKept.text|escape}{/if}</textarea>
										<button type="submit" class="xmlEditorComments__button xmlEditorComments__button--primary">{translate key="plugins.generic.xmlEditor.comments.reply.submit"}</button>
									</form>
								</details>
								<details class="xmlEditorComments__action" name="comment-{$comment.id|escape}-action"{if $keptHere && $pubreadyKept.action === 'resolve'} open{/if}>
									<summary class="xmlEditorComments__button xmlEditorComments__button--resolve">{translate key="plugins.generic.xmlEditor.comments.resolve"}</summary>
									<form class="xmlEditorComments__form" method="post" action="{$pubreadyActionUrl|escape}">
										{csrf}
										<input type="hidden" name="action" value="resolve">
										<input type="hidden" name="commentId" value="{$comment.id|escape}">
										<label for="note-{$comment.id|escape}">{translate key="plugins.generic.xmlEditor.comments.resolveNote"}</label>
										<textarea id="note-{$comment.id|escape}" name="text" rows="2" maxlength="{$pubreadyMaxNote|escape}">{if $keptHere && $pubreadyKept.action === 'resolve'}{$pubreadyKept.text|escape}{/if}</textarea>
										<button type="submit" class="xmlEditorComments__button xmlEditorComments__button--done">{translate key="plugins.generic.xmlEditor.comments.resolve"}</button>
									</form>
								</details>
							{else}
								<form class="xmlEditorComments__form" method="post" action="{$pubreadyActionUrl|escape}">
									{csrf}
									<input type="hidden" name="action" value="reopen">
									<input type="hidden" name="commentId" value="{$comment.id|escape}">
									<button type="submit" class="xmlEditorComments__button xmlEditorComments__button--secondary">{translate key="plugins.generic.xmlEditor.comments.reopen"}</button>
								</form>
							{/if}
						</div>
					</article>
					{/if}
				{/foreach}
			</div>

			<aside class="xmlEditorComments__sidebar">
				<section class="xmlEditorComments__panel" aria-labelledby="xmlEditorComments-progress">
					<h2 id="xmlEditorComments-progress" class="xmlEditorComments__panelTitle">{translate key="plugins.generic.xmlEditor.comments.progress.title"}</h2>
					<p class="xmlEditorComments__panelText">
						{translate key="plugins.generic.xmlEditor.comments.progress" resolved=$pubreadyResolvedTotal|escape total=$pubreadyTotal|escape}
						&middot;
						{if $pubreadyOpenTotal}
							{translate key="plugins.generic.xmlEditor.comments.progress.open" waiting=$pubreadyOpenTotal|escape}
						{else}
							{translate key="plugins.generic.xmlEditor.comments.progress.done"}
						{/if}
					</p>
					<div class="xmlEditorComments__progress" role="progressbar" aria-label="{translate key="plugins.generic.xmlEditor.comments.progress.label"}" aria-valuemin="0" aria-valuemax="{$pubreadyTotal|escape}" aria-valuenow="{$pubreadyResolvedTotal|escape}">
						<div class="xmlEditorComments__progressBar" style="width: {$pubreadyProgressPct|escape}%"></div>
					</div>
				</section>
				<section class="xmlEditorComments__panel" aria-labelledby="xmlEditorComments-help">
					<h2 id="xmlEditorComments-help" class="xmlEditorComments__panelTitle">{translate key="plugins.generic.xmlEditor.comments.help.title"}</h2>
					<p class="xmlEditorComments__panelText">{translate key="plugins.generic.xmlEditor.comments.help.ask"}</p>
					<p class="xmlEditorComments__panelText">{translate key="plugins.generic.xmlEditor.comments.help.resolve"}</p>
				</section>
			</aside>
		</div>
	{/if}
</div>
{/block}
