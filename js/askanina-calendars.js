/*
 * SPDX-FileCopyrightText: Ramin Berwers
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
/**
 * Settings › Personal (lib/Settings/CalendarChoice.php): a checkbox per calendar (and the send switch, once there are notices),
 * saved on every change (Controller/SettingsController.php).
 */
(function () {
	'use strict'

	function settings() {
		try {
			if (window.OCP && OCP.InitialState && typeof OCP.InitialState.loadState === 'function') return OCP.InitialState.loadState('askanina', 'calendars')
		} catch (error) {
			return null
		}
		return null
	}

	function start() {
		var state = settings()
		var list = document.getElementById('askanina-calendars-list')
		var saved = document.getElementById('askanina-calendars-saved')
		var send = document.getElementById('askanina-send')
		var notCleared = document.getElementById('askanina-not-cleared')
		if (!state || !list) return
		if (send) send.checked = state.send === true
		var calendars = state.calendars && typeof state.calendars === 'object' ? state.calendars : {}
		var chosen = Array.isArray(state.chosen) ? state.chosen : []

		function save(event) {
			var switched = !!send && !!event && event.target === send
			var checked = Array.prototype.filter.call(list.querySelectorAll('input[type=checkbox]'), function (box) { return box.checked })
				.map(function (box) { return box.value })
			fetch(OC.generateUrl('/apps/askanina/settings/calendars'), {
				method: 'POST',
				headers: { 'Content-Type': 'application/json', requesttoken: OC.requestToken },
				body: JSON.stringify({ calendars: checked, send: !!send && send.checked })
			}).then(function (response) {
				return response.ok ? response.json() : null
			}).then(function (answer) {
				if (!answer) return
				if (notCleared) notCleared.classList.toggle('hidden', answer.cleared !== false)
				// The status lines are drawn by the server.
				if (switched && answer.cleared !== false) window.location.reload()
				if (!saved) return
				saved.classList.remove('hidden')
				setTimeout(function () { saved.classList.add('hidden') }, 2000)
			})
		}

		if (send) send.addEventListener('change', save)

		Object.keys(calendars).forEach(function (key) {
			var item = document.createElement('li')
			var label = document.createElement('label')
			var box = document.createElement('input')
			box.type = 'checkbox'
			box.value = key
			box.checked = chosen.indexOf(key) !== -1
			box.addEventListener('change', save)
			label.appendChild(box)
			label.appendChild(document.createTextNode(' ' + calendars[key]))
			item.appendChild(label)
			list.appendChild(item)
		})
	}

	if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start)
	else start()
})()
