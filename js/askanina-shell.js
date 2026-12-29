/*
 * SPDX-FileCopyrightText: Ramin Berwers
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
/**
 * The AskAnina page in Nextcloud (App Store app): the AskAnina web app runs in a frame from its own
 * address, another origin. This script only talks to that frame by postMessage, and only with the
 * web app's origin (from the app's configuration) and the frame's own window:
 *  - the frame says hello; this page answers with Nextcloud's light/dark theme (the welcome);
 *  - the frame sends its menu entries; this page draws them in Nextcloud's left pane;
 *  - a chosen entry is asked of the frame (askanina:navigate), never set from here;
 *  - signed in, the frame sends a one-time code that links its AskAnina account to this user;
 *  - not signed in, the frame may ask for a one-time code to start without a registration form;
 *  - the frame reads this user's own calendars: it asks, this page asks Nextcloud (PROPFIND and
 *    REPORT only, only inside the user's own calendar folder) and hands back the answer. The answer
 *    stays in the browser; this page and the frame send it nowhere (owner 2026-12-28).
 *  - the frame shows a ride's route: it asks for one file by name, this page reads it in the user's
 *    AskAnina/Trips folder only (GET, nothing else of the files) and hands it back as it is (sealed
 *    with the user's key; owner 2026-12-29).
 * The session and password are never passed, and no other file. See README.md.
 */
(function () {
	'use strict'

	var PROTOCOL = 1

	function ready(callback) {
		if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', callback)
		else callback()
	}

	/** This app's settings from Nextcloud's initial state (appOrigin). */
	function settings(key) {
		try {
			if (window.OCP && OCP.InitialState && typeof OCP.InitialState.loadState === 'function') return OCP.InitialState.loadState('askanina', key)
		} catch (error) {
			// Fall back to the element Nextcloud writes the state into.
		}
		var element = document.getElementById('initial-state-askanina-' + key)
		if (!element) return null
		try {
			return JSON.parse(atob(element.value))
		} catch (error) {
			return null
		}
	}

	/** The theme Nextcloud shows (body data-themes), or null when it follows the device. */
	function theme() {
		var body = document.body
		if (!body) return null
		var themes = String(body.getAttribute('data-themes') || '').split(',').map(function (item) { return item.trim() })
		if (themes.some(function (item) { return item.indexOf('dark') === 0 }) || body.hasAttribute('data-theme-dark')) return 'dark'
		if (themes.some(function (item) { return item.indexOf('light') === 0 }) || body.hasAttribute('data-theme-light')) return 'light'
		return null
	}

	function icon(path) {
		var image = document.createElement('img')
		var svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><path fill="#000" d="' + String(path).replace(/[^0-9A-Za-z .,\-]/g, '') + '"/></svg>'
		image.src = 'data:image/svg+xml,' + encodeURIComponent(svg)
		image.alt = ''
		return image
	}

	function start() {
		var state = settings('shell')
		var appOrigin = state && typeof state.appOrigin === 'string' ? state.appOrigin : ''
		var chosenCalendars = state && Array.isArray(state.calendars) ? state.calendars : []
		var frame = document.getElementById('askanina-frame')
		var pane = document.getElementById('app-navigation')
		var list = document.getElementById('askanina-nav-list')
		var settingsArea = document.getElementById('app-settings')
		var settingsButton = document.getElementById('askanina-nav-settings')
		var loader = document.getElementById('askanina-loading')
		if (!appOrigin || !frame || !pane || !list) return

		var nextcloudTheme = theme()
		if (loader && nextcloudTheme) loader.classList.add('askanina-loading--' + nextcloudTheme)
		function loaded() { if (loader) loader.classList.add('askanina-loading--done') }
		frame.addEventListener('load', loaded)
		// A frame that never says it loaded (blocked, offline) does not keep the logo for ever behind it.
		setTimeout(loaded, 20000)

		function send(message) {
			if (frame.contentWindow) frame.contentWindow.postMessage(message, appOrigin)
		}

		/** The signed-in frame's one-time code, to this app's own route with Nextcloud's request token. */
		function link(code) {
			if (!window.OC) return
			fetch(OC.generateUrl('/apps/askanina/link'), {
				method: 'POST',
				headers: { 'Content-Type': 'application/json', requesttoken: OC.requestToken },
				body: JSON.stringify({ code: code })
			})
		}

		/** The frame wants to start without a form: a one-time code from this app's own route. */
		function askStart() {
			if (!window.OC) return
			fetch(OC.generateUrl('/apps/askanina/start'), { method: 'POST', headers: { requesttoken: OC.requestToken } })
				.then(function (response) { return response.json() })
				.catch(function () { return { code: null, reason: 'unavailable' } })
				.then(function (answer) { send({ type: 'askanina:start-code', v: PROTOCOL, code: answer.code || null, reason: answer.reason || null }) })
		}

		/** This user's own calendar folder on this Nextcloud, or null. */
		function calendarHome() {
			var user = window.OC && OC.getCurrentUser ? OC.getCurrentUser() : null
			if (!user || !user.uid || !OC.linkToRemote) return null
			return new URL(OC.linkToRemote('dav') + '/calendars/' + encodeURIComponent(user.uid) + '/', window.location.href).href
		}

		/** The calendar a path is in (null: the folder of calendars itself). */
		function folderOf(path, homePath) {
			var name = path.slice(homePath.length).split('/')[0]
			try {
				return name ? decodeURIComponent(name) : null
			} catch (error) {
				return name
			}
		}

		/** The folder's list without the calendars that are not checked; unreadable: nothing of it. */
		function chosenOnly(text, homePath) {
			var xml = new DOMParser().parseFromString(text, 'application/xml')
			if (xml.getElementsByTagName('parsererror').length) return ''
			Array.prototype.slice.call(xml.getElementsByTagNameNS('DAV:', 'response')).forEach(function (entry) {
				var href = entry.getElementsByTagNameNS('DAV:', 'href')[0]
				var path = href ? new URL(href.textContent.trim(), window.location.href).pathname : ''
				var folder = path.indexOf(homePath) === 0 ? folderOf(path, homePath) : ''
				if (folder !== null && chosenCalendars.indexOf(folder) === -1) entry.parentNode.removeChild(entry)
			})
			return new XMLSerializer().serializeToString(xml)
		}

		/** Reading only, and only inside that folder: anything else is refused without asking Nextcloud. */
		function calendarRead(data) {
			var id = data.id
			if (typeof id !== 'number') return
			function answer(status, text) { send({ type: 'askanina:calendar-answer', v: PROTOCOL, id: id, status: status, text: text }) }
			var home = calendarHome()
			var url = null
			try {
				url = home && typeof data.url === 'string' ? new URL(data.url, home) : null
			} catch (error) {
				url = null
			}
			var inside = url && url.origin === new URL(home).origin && url.pathname.indexOf(new URL(home).pathname) === 0 && !/%2e|%2f|%5c/i.test(url.pathname)
			if (!inside || (data.method !== 'PROPFIND' && data.method !== 'REPORT') || typeof data.body !== 'string' || data.body.length > 20000) return answer(403, '')
			// Only the calendars checked in Settings › Personal: the list of the folder leaves the others out.
			var homePath = new URL(home).pathname
			var folder = folderOf(url.pathname, homePath)
			if (folder === null ? data.method !== 'PROPFIND' : chosenCalendars.indexOf(folder) === -1) return answer(403, '')
			fetch(url.href, {
				method: data.method,
				headers: { 'Content-Type': 'application/xml; charset=utf-8', Depth: data.depth === '1' ? '1' : '0', requesttoken: OC.requestToken },
				body: data.body,
				credentials: 'same-origin',
				redirect: 'error'
			})
				.then(function (response) { return response.text().then(function (text) { answer(response.status, folder === null ? chosenOnly(text, homePath) : text) }) })
				.catch(function () { answer(0, '') })
		}

		/** One ride's route: a file by name in the user's AskAnina/Trips folder, reading only. */
		function routeRead(data) {
			var id = data.id
			if (typeof id !== 'number') return
			function answer(status, text) { send({ type: 'askanina:route-answer', v: PROTOCOL, id: id, status: status, text: text }) }
			var user = window.OC && OC.getCurrentUser ? OC.getCurrentUser() : null
			if (!user || !user.uid || !OC.linkToRemote || typeof data.name !== 'string' || !/^[A-Za-z0-9-]{8,40}\.json$/.test(data.name)) return answer(403, '')
			fetch(new URL(OC.linkToRemote('dav') + '/files/' + encodeURIComponent(user.uid) + '/AskAnina/Trips/' + data.name, window.location.href).href, {
				method: 'GET',
				headers: { requesttoken: OC.requestToken },
				credentials: 'same-origin',
				redirect: 'error'
			})
				.then(function (response) { return response.text().then(function (text) { answer(response.status, response.status === 200 && text.length <= 1000000 ? text : '') }) })
				.catch(function () { answer(0, '') })
		}

		var settingsHref = null
		function open(href) {
			if (typeof href !== 'string' || href.indexOf('#/') !== 0) return
			send({ type: 'askanina:navigate', href: href })
			document.body.classList.remove('snapjs-left')
		}

		function draw(message) {
			var items = Array.isArray(message.items) ? message.items : []
			pane.classList.toggle('askanina-nav--empty', items.length === 0)
			pane.setAttribute('aria-label', typeof message.label === 'string' ? message.label : 'AskAnina')
			list.textContent = ''
			var firstPinned = true
			items.forEach(function (item) {
				if (!item || typeof item.href !== 'string') return
				var entry = document.createElement('li')
				if (item.active) entry.classList.add('active')
				if (item.pinned) {
					entry.classList.add('pinned')
					if (firstPinned) entry.classList.add('first-pinned')
					firstPinned = false
				}
				var link = document.createElement('a')
				link.href = '#'
				if (item.active) link.setAttribute('aria-current', 'page')
				link.appendChild(icon(item.icon))
				link.appendChild(document.createTextNode(String(item.label || '')))
				link.addEventListener('click', function (event) {
					event.preventDefault()
					open(item.href)
				})
				entry.appendChild(link)
				list.appendChild(entry)
			})
			var hasSettings = !!(message.settings && typeof message.settings.href === 'string')
			settingsHref = hasSettings ? message.settings.href : null
			if (settingsArea) settingsArea.classList.toggle('askanina-nav--empty', !hasSettings)
			if (hasSettings && settingsButton) settingsButton.textContent = String(message.settings.label || '')
		}

		if (settingsButton) settingsButton.addEventListener('click', function () { open(settingsHref) })

		window.addEventListener('message', function (event) {
			// Only the AskAnina frame itself, from the web app's own origin.
			if (event.origin !== appOrigin || event.source !== frame.contentWindow) return
			var data = event.data
			if (!data || typeof data.type !== 'string') return
			if (data.type === 'askanina:shell-hello' && data.v === PROTOCOL) {
				send({ type: 'askanina:shell-welcome', v: PROTOCOL, appOrigin: appOrigin, theme: nextcloudTheme, link: true, start: true, routes: true, calendarHome: calendarHome() })
				// Entries sent before this script listened were lost: ask for them again.
				send({ type: 'askanina:navigation-ready' })
				loaded()
			} else if (data.type === 'askanina:navigation') draw(data)
			else if (data.type === 'askanina:link-code' && typeof data.code === 'string') link(data.code)
			else if (data.type === 'askanina:start-request') askStart()
			else if (data.type === 'askanina:calendar-request' && data.v === PROTOCOL) calendarRead(data)
			else if (data.type === 'askanina:route-request' && data.v === PROTOCOL) routeRead(data)
		})

		// The app may have sent its entries before this script ran: ask again once it is there.
		frame.addEventListener('load', function () { send({ type: 'askanina:navigation-ready' }) })
	}

	ready(start)
})()
