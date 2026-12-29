<?php
/*
 * SPDX-FileCopyrightText: Ramin Berwers
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
/** @var \OCP\IL10N $l */
?>
<div id="askanina-calendars-settings" class="section">
	<h2><?php p($l->t('AskAnina: which calendars')); ?></h2>
	<p><?php p($l->t('The calendars you tick here are shown in AskAnina inside Nextcloud. Your browser reads them; appointment titles are not sent to the AskAnina server, unless you choose to send one yourself. For leave times, your home address and the places and times of your appointments are sent.')); ?></p>
	<?php /* The send switch is not shown until notices are made from what it sends (Sync::available). */ ?>
	<?php if ($_['notices']): ?>
		<p><?php p($l->t('With the box below on, AskAnina also gets the start, end and location of each appointment with a location in the next 14 days, with a hashed ID, so it can tell you when to leave. Titles, attendees and notes are not sent.')); ?></p>
		<p><label><input type="checkbox" id="askanina-send"> <?php p($l->t('Send my appointments to AskAnina')); ?></label></p>
		<?php if (!$_['linked']): ?>
			<p class="warning"><?php p($l->t('Not linked yet: open AskAnina in the menu above and sign in. Nothing is sent until then.')); ?></p>
		<?php endif; ?>
		<p id="askanina-not-cleared" class="warning hidden"><?php p($l->t('AskAnina could not be reached. Appointments it received earlier are deleted from its server within 25 hours.')); ?></p>
	<?php endif; ?>
	<ul id="askanina-calendars-list"></ul>
	<?php if ($_['notices']): ?>
	<?php foreach ($_['failed'] as $name): ?>
		<p class="warning"><?php p($l->t('Could not read the calendar "%s". Nothing is sent until it can be read again.', [$name])); ?></p>
	<?php endforeach; ?>
	<p><?php p($_['lastSync'] === null ? $l->t('Last successful synchronisation: never') : $l->t('Last successful synchronisation: %s', [$_['lastSync']])); ?></p>
	<p><?php p($l->t('Appointments skipped at the last synchronisation: %s', [$_['skipped']])); ?></p>
	<?php endif; ?>
	<p id="askanina-calendars-saved" class="hidden"><?php p($l->t('Saved.')); ?></p>
</div>
