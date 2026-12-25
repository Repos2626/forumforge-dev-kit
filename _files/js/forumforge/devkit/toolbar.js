/* Developer kit: the toolbar on the forum */
(() => {
	'use strict'

	const source = document.getElementById('ffdkData')
	if (!source || window.ffdkLoaded) return
	window.ffdkLoaded = true
	const data = JSON.parse(source.textContent)
	const T = (name, values) => {
		let text = data.text[name] || name
		for (const key in values || {}) text = text.replaceAll('{' + key + '}', () => values[key])
		return text
	}

	// ---------------------------------------------------------------- small helpers

	const el = (tag, attrs, ...children) => {
		const node = document.createElement(tag)
		for (const key in attrs || {}) {
			const value = attrs[key]
			if (value === null || value === undefined || value === false) continue
			if (key.startsWith('on')) node.addEventListener(key.slice(2), value)
			else node.setAttribute(key, value === true ? '' : value)
		}
		for (const child of children.flat(Infinity)) {
			if (child !== null && child !== undefined && child !== false) node.append(child)
		}
		return node
	}
	const link = (href, text, cls) => href ? el('a', { href, target: '_blank', class: cls || null }, text) : el('span', { class: cls || null }, text)
	let language
	try { language = Intl.getCanonicalLocales(data.language)[0] } catch (e) {} // a language can have a code that browsers don't know
	const number = (value, digits) => value.toLocaleString(language, { minimumFractionDigits: digits, maximumFractionDigits: digits })
	const ms = seconds => number(seconds * 1000, seconds < 0.01 ? 2 : 1) + ' ms'
	const heading = (text, hint) => el('h3', {}, text, hint ? el('small', {}, hint) : null)

	const copyText = async (text, button) => {
		let done = true
		try {
			await navigator.clipboard.writeText(text)
		} catch (e) {
			// without https there is no clipboard object
			const area = el('textarea', { style: 'position:fixed;top:0;left:0;opacity:0' })
			area.value = text
			document.body.append(area)
			area.select()
			done = document.execCommand('copy')
			area.remove()
		}
		const before = button.dataset.label || button.textContent
		button.dataset.label = before
		button.textContent = done ? T('copied') : T('copy_failed')
		clearTimeout(button.timer)
		button.timer = setTimeout(() => { button.textContent = before }, 1400)
	}
	const copyButton = text => el('button', { type: 'button', class: 'copy', onclick: e => copyText(text, e.currentTarget) }, T('copy'))

	const setCookie = on => {
		document.cookie = data.cookie + '=' + (on ? '1' : '') + '; path=' + data.cookiePath + '; samesite=lax' + (on ? '' : '; max-age=0')
	}
	const store = {
		get: key => { try { return sessionStorage.getItem('ffdk_' + key) } catch (e) { return null } },
		set: (key, value) => { try { sessionStorage.setItem('ffdk_' + key, value) } catch (e) {} },
	}

	// ---------------------------------------------------------------- frame

	const CSS = `
:host { all: initial; }
* { box-sizing: border-box; }
[hidden] { display: none !important; }
.root {
	--bg: #fff; --soft: #f4f5f7; --line: #d9dce1; --text: #1d2126; --dim: #5d6570; --link: #0b62c4; --on: #0b62c4; --on-text: #fff; --mark: #fff3c9; --code: #8a2252;
	font: 13px/1.45 system-ui, "Segoe UI", Roboto, Arial, sans-serif; color: var(--text); text-align: start;
}
.root.dark { --bg: #1e2125; --soft: #282c31; --line: #3b4047; --text: #e6e8eb; --dim: #a2a9b3; --link: #7db4f5; --on: #3a86dc; --on-text: #fff; --mark: #4a4124; --code: #f0a3c4; }
button, input { font: inherit; color: inherit; }
a { color: var(--link); text-decoration: none; } a:hover { text-decoration: underline; }
code, .code { font-family: ui-monospace, Consolas, Menlo, monospace; font-size: 12px; overflow-wrap: anywhere; }
.opener { position: fixed; bottom: 12px; z-index: 2147483000; padding: 6px 11px; border: 1px solid var(--line); border-radius: 4px; background: var(--bg); cursor: pointer; font-weight: 600; box-shadow: 0 1px 4px rgb(0 0 0 / .2); opacity: .75; }
.opener:hover, .opener:focus-visible { opacity: 1; }
.left { left: 12px; } .right { right: 12px; }
.panel { position: fixed; left: 0; right: 0; bottom: 0; z-index: 2147483000; display: flex; flex-direction: column; background: var(--bg); border-top: 1px solid var(--line); box-shadow: 0 -2px 10px rgb(0 0 0 / .15); }
.grip { position: absolute; top: -4px; left: 0; right: 0; height: 8px; cursor: ns-resize; touch-action: none; }
.bar { display: flex; align-items: stretch; background: var(--soft); border-bottom: 1px solid var(--line); overflow-x: auto; flex: none; }
.bar button { border: 0; background: none; padding: 8px 13px; cursor: pointer; white-space: nowrap; border-right: 1px solid var(--line); }
.bar button:hover { background: var(--bg); }
.bar button[aria-selected=true] { background: var(--bg); font-weight: 600; box-shadow: inset 0 2px 0 var(--on); }
.bar .pick[aria-pressed=true] { background: var(--on); color: var(--on-text); }
.bar .space { flex: 1; border-right: 1px solid var(--line); }
.body { overflow: auto; padding: 12px 14px 18px; flex: 1; overscroll-behavior: contain; }
.columns { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1.25fr); gap: 0 28px; }
h3 { font-size: 13px; margin: 14px 0 6px; padding: 0; } h3:first-child { margin-top: 0; }
h3 small { font-weight: 400; color: var(--dim); font-size: 12px; margin-left: 8px; }
p { margin: 0 0 8px; } .dim { color: var(--dim); }
.path { display: flex; flex-wrap: wrap; gap: 3px; margin: 0 0 10px; }
.path button { border: 1px solid var(--line); background: var(--soft); border-radius: 3px; padding: 1px 6px; cursor: pointer; max-width: 260px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.path button[aria-current] { background: var(--on); border-color: var(--on); color: var(--on-text); }
.chips { display: flex; flex-wrap: wrap; gap: 5px; }
.chip { display: inline-flex; border: 1px solid var(--line); border-radius: 3px; overflow: hidden; }
.chip label { padding: 2px 7px; cursor: pointer; } .chip input { margin: 0 5px 0 0; vertical-align: -2px; }
.copy { border: 1px solid var(--line); background: var(--soft); border-radius: 3px; padding: 2px 9px; cursor: pointer; flex: none; }
.copy:hover { background: var(--bg); }
.selector { display: flex; gap: 6px; margin: 8px 0 4px; }
.selector input { flex: 1; min-width: 0; padding: 4px 7px; border: 1px solid var(--line); border-radius: 3px; background: var(--bg); font-family: ui-monospace, Consolas, monospace; font-size: 12px; }
ul.plain { list-style: none; margin: 0; padding: 0; } ul.plain > li { padding: 5px 0; border-top: 1px solid var(--line); } ul.plain > li:first-child { border-top: 0; }
.rule { border: 1px solid var(--line); border-radius: 3px; margin: 0 0 8px; }
.rule header { display: flex; gap: 10px; justify-content: space-between; flex-wrap: wrap; padding: 5px 9px; background: var(--soft); border-bottom: 1px solid var(--line); }
.rule pre { margin: 0; padding: 7px 9px; white-space: pre-wrap; overflow-wrap: anywhere; }
.rule footer { padding: 5px 9px; border-top: 1px solid var(--line); display: flex; flex-wrap: wrap; gap: 2px 14px; }
table { border-collapse: collapse; width: 100%; } th, td { text-align: left; padding: 5px 10px 5px 0; border-bottom: 1px solid var(--line); vertical-align: top; } th { font-weight: 600; }
td.n, th.n { text-align: right; white-space: nowrap; font-variant-numeric: tabular-nums; }
.scroll { overflow-x: auto; }
.meter { height: 5px; background: var(--soft); min-width: 70px; margin-top: 3px; } .meter i { display: block; height: 100%; background: var(--on); }
.facts { display: flex; flex-wrap: wrap; gap: 4px 28px; margin: 0 0 12px; } .facts b { font-size: 17px; font-weight: 600; margin-right: 5px; }
.filter { width: 100%; max-width: 340px; padding: 5px 8px; border: 1px solid var(--line); border-radius: 3px; background: var(--bg); margin: 0 0 8px; }
.tag { background: var(--mark); border-radius: 3px; padding: 0 5px; font-size: 12px; }
.cover { position: fixed; inset: 0; z-index: 2147482998; cursor: crosshair; }
.box { position: fixed; z-index: 2147482999; pointer-events: none; background: rgb(35 120 220 / .2); outline: 2px solid rgb(35 120 220); }
.box span { position: absolute; left: -2px; bottom: 100%; background: rgb(25 95 180); color: #fff; padding: 1px 7px; white-space: nowrap; max-width: 90vw; overflow: hidden; text-overflow: ellipsis; font: 12px/1.6 ui-monospace, Consolas, monospace; }
.box.low span { bottom: auto; top: 0; }
@media (max-width: 760px) { .columns { grid-template-columns: minmax(0, 1fr); } .bar button { padding: 9px 11px; } }
`
	const host = document.createElement('div')
	host.id = 'ffdk'
	const shadow = host.attachShadow({ mode: 'open' })
	const root = el('div', { class: 'root', dir: 'ltr' })
	shadow.append(el('style', {}, CSS), root)
	document.body.append(host)

	const setColors = () => {
		const colors = getComputedStyle(document.body).backgroundColor.match(/[\d.]+/g) || []
		const visible = colors.length < 4 || +colors[3] > 0.5
		const page = visible ? colors : (getComputedStyle(document.documentElement).backgroundColor.match(/[\d.]+/g) || [255, 255, 255])
		const dark = page.length < 4 || +page[3] > 0.5 ? (page[0] * 3 + page[1] * 6 + +page[2]) / 10 < 110 : false
		root.classList.toggle('dark', dark)
	}
	setColors()
	new MutationObserver(setColors).observe(document.documentElement, { attributes: true, attributeFilter: ['data-variation', 'data-color-scheme', 'class', 'style'] })

	if (!data.open) {
		root.append(el('button', { type: 'button', class: 'opener ' + data.side, title: T('open_hint'), onclick: () => { setCookie(true); location.reload() } }, T('title')))
		return
	}

	// ---------------------------------------------------------------- which template a part of the page comes from

	// the comments around each template are read once and then removed, so that styles and scripts don't notice them
	const origin = new WeakMap()
	const readMarks = () => {
		const walker = document.createTreeWalker(document, NodeFilter.SHOW_ELEMENT | NodeFilter.SHOW_COMMENT)
		let open = []
		const marks = []
		for (let node = walker.nextNode(); node; node = walker.nextNode()) {
			if (node.nodeType === 1) {
				if (open.length) origin.set(node, open)
				continue
			}
			const m = /^ffdk([+-])(.+)$/.exec(node.data)
			if (!m) continue
			marks.push(node)
			if (m[1] === '+') open = open.concat(m[2])
			else {
				const at = open.lastIndexOf(m[2])
				if (at >= 0) open = open.slice(0, at)
			}
		}
		marks.forEach(node => node.remove())
	}
	readMarks()
	const templatesOf = node => {
		for (let n = node; n; n = n.parentElement) if (origin.has(n)) return [...origin.get(n)].reverse()
		return []
	}

	// ---------------------------------------------------------------- choosing a part

	const canPick = data.parts.css || data.parts.templates
	let current = null
	let picking = false
	const box = el('div', { class: 'box', hidden: true }, el('span'))
	// lies over the page while a part is chosen, because embedded pages and disabled buttons don't pass on clicks
	const cover = el('div', { class: 'cover', hidden: true })
	root.append(cover, box)

	const nameOf = node => {
		const classes = [...node.classList].filter(c => !/^(is-|js-|has-)/.test(c))
		return node.localName + (classes.length ? '.' + classes.slice(0, 2).join('.') : '')
	}
	const showBox = node => {
		if (!node || !node.isConnected) { box.hidden = true; return }
		const r = node.getBoundingClientRect()
		box.hidden = false
		Object.assign(box.style, { left: r.left + 'px', top: r.top + 'px', width: r.width + 'px', height: r.height + 'px' })
		box.classList.toggle('low', r.top < 24)
		const template = templatesOf(node)[0]
		box.firstChild.textContent = nameOf(node) + (template ? '  ·  ' + template.replace(/^public:/, '') : '')
	}
	const target = event => {
		cover.hidden = true
		const node = document.elementFromPoint(event.clientX, event.clientY)
		cover.hidden = false
		return node && node !== host && node !== document.documentElement ? node : null
	}
	const onMove = event => showBox(event.composedPath().includes(panel) ? null : target(event))
	const onPick = event => {
		if (event.composedPath().includes(panel)) return
		// a touch that is cancelled is never followed by a click
		if (event.type !== 'touchstart') event.preventDefault()
		event.stopImmediatePropagation()
		if (event.type !== 'click') return
		const node = target(event)
		setPicking(false)
		if (node) select(node)
	}
	const onKey = event => {
		if (event.key === 'Escape') { event.preventDefault(); event.stopImmediatePropagation(); setPicking(false) }
	}
	const pickEvents = ['pointerdown', 'mousedown', 'pointerup', 'mouseup', 'touchstart', 'click', 'auxclick']
	const setPicking = on => {
		if (picking === on) return
		picking = on
		pickButton.setAttribute('aria-pressed', on)
		const change = on ? 'addEventListener' : 'removeEventListener'
		document[change]('mousemove', onMove, true)
		window[change]('keydown', onKey, true)
		pickEvents.forEach(name => window[change](name, onPick, { capture: true, passive: false }))
		cover.hidden = !on
		if (!on) box.hidden = true
	}

	// ---------------------------------------------------------------- tabs

	const body = el('div', { class: 'body', role: 'tabpanel', tabindex: '0' })
	const tabs = {}
	const bar = el('div', { class: 'bar', role: 'tablist' })
	const pickButton = el('button', { type: 'button', class: 'pick', 'aria-pressed': 'false', onclick: () => { setPicking(!picking); if (picking) show('part') } }, T('pick'))
	const panel = el('div', { class: 'panel', role: 'region', 'aria-label': T('title') }, el('div', { class: 'grip' }), bar, body)

	const show = name => {
		if (!tabs[name]) name = Object.keys(tabs)[0]
		store.set('tab', name)
		for (const key in tabs) tabs[key].button.setAttribute('aria-selected', key === name)
		body.replaceChildren(...[tabs[name].draw()].flat())
		body.scrollTop = 0
	}
	const addTab = (name, title, draw) => {
		const button = el('button', { type: 'button', role: 'tab', 'aria-selected': 'false', onclick: () => show(name) }, title)
		tabs[name] = { button, draw }
		bar.append(button)
	}
	if (canPick) bar.append(pickButton)

	// ---------------------------------------------------------------- tab: selected part

	let lookupId = 0
	const generic = /^(is-|js-|has-|u-|template-)/
	const suggestSelector = node => {
		const useful = [...node.classList].filter(c => !generic.test(c))
		const own = useful.sort((a, b) => count('.' + CSS_escape(a)) - count('.' + CSS_escape(b)))[0]
		if (own) return '.' + CSS_escape(own)
		const id = node.getAttribute('id') // node.id is something else in a form with a field called id
		if (id && !/^(js-)?_?(xf|ui)|\d/i.test(id)) return '#' + CSS_escape(id)
		for (let n = node.parentElement; n && n !== document.body; n = n.parentElement) {
			const c = [...n.classList].filter(c => !generic.test(c))[0]
			if (c) return '.' + CSS_escape(c) + ' ' + node.localName
		}
		return node.localName
	}
	const CSS_escape = text => window.CSS.escape(text)
	const count = selector => { try { return document.querySelectorAll(selector).length } catch (e) { return 0 } }

	const templateRow = (name, info) => {
		const [title, macro] = name.replace(/^public:/, '').split('::')
		info = info || (data.templates || {})[title]
		return el('li', {},
			link(info && info.link, el('code', {}, title)),
			macro ? [' ', el('span', { class: 'dim' }, T('macro', { name: macro }))] : null,
			info && info.changed ? [' ', el('span', { class: 'tag' }, T('changed_in_style'))] : null,
			el('div', { class: 'dim' }, info ? (info.addon || T('own_template')) : '',
				info && info.by.length ? ' · ' + T('changed_by', { addons: info.by.join(', ') }) : ''))
	}

	const drawPart = () => {
		if (!current || !current.isConnected) {
			return [el('p', {}, T('pick_first')), el('p', { class: 'dim' }, T('pick_first_hint'))]
		}
		const node = current
		const chain = []
		for (let n = node; n && n !== document.documentElement; n = n.parentElement) chain.unshift(n)
		const path = el('div', { class: 'path' }, chain.slice(-9).map(n => el('button', {
			type: 'button', 'aria-current': n === node ? 'true' : null, onclick: () => select(n),
			onmouseenter: () => showBox(n), onmouseleave: () => showBox(null),
		}, nameOf(n))))

		const left = el('div')
		const right = el('div')
		if (data.parts.css) {
			const input = el('input', { type: 'text', spellcheck: 'false', 'aria-label': T('selector') })
			const matches = el('p', { class: 'dim' })
			const update = () => {
				let n = -1
				try { n = document.querySelectorAll(input.value).length } catch (e) {}
				matches.textContent = n < 0 ? T('selector_wrong') : n === 1 ? T('matches_one') : T('matches_many', { number: n })
			}
			input.value = suggestSelector(node)
			input.addEventListener('input', update)
			update()
			const classes = [...node.classList]
			const boxes = classes.map(c => el('input', { type: 'checkbox', value: c }))
			const own = input.value
			boxes.forEach(b => {
				b.checked = own === '.' + CSS_escape(b.value)
				b.addEventListener('change', () => {
					const chosen = boxes.filter(x => x.checked).map(x => '.' + CSS_escape(x.value)).join('')
					input.value = chosen || suggestSelector(node)
					update()
				})
			})
			left.append(heading(T('css_classes')),
				classes.length ? el('div', { class: 'chips' }, boxes.map((b, i) => el('span', { class: 'chip' }, el('label', {}, b, el('code', {}, classes[i]))))) : el('p', { class: 'dim' }, T('no_classes')),
				heading(T('selector'), T('selector_hint')),
				el('div', { class: 'selector' }, input,
					el('button', { type: 'button', class: 'copy', onclick: e => copyText(input.value + ' {\n\t\n}\n', e.currentTarget) }, T('copy_rule')),
					el('button', { type: 'button', class: 'copy', onclick: e => copyText(input.value, e.currentTarget) }, T('copy'))),
				matches)
			right.append(heading(T('css_rules')), el('p', { class: 'dim' }, T('loading')))
			loadRules(node, right)
		}
		if (data.parts.templates) {
			const names = templatesOf(node)
			left.append(...[heading(T('templates'), T('templates_hint')),
				names.length ? el('ul', { class: 'plain' }, names.map(n => templateRow(n)))
					: [el('p', { class: 'dim' }, T('container_template')), (data.templates || {}).PAGE_CONTAINER ? el('ul', { class: 'plain' }, templateRow('PAGE_CONTAINER')) : null].filter(Boolean)].flat())
		}
		return [path, data.parts.css ? el('div', { class: 'columns' }, left, right) : left]
	}

	const loadRules = async (node, box) => {
		const id = ++lookupId
		let result
		try {
			const form = new FormData()
			form.append('_xfToken', data.csrf)
			form.append('_xfResponseType', 'json')
			form.append('style_id', data.style)
			;['<' + node.localName, ...node.classList].slice(0, 60).forEach(c => form.append('classes[]', c))
			const response = await fetch(data.lookup, { method: 'POST', body: form, headers: { 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
			result = await response.json()
			if (!result.rules) throw new Error()
		} catch (e) {
			if (id === lookupId) box.replaceChildren(heading(T('css_rules')), el('p', {}, T('rules_failed')))
			return
		}
		if (id !== lookupId) return

		// rules for a state, such as :hover, are shown with the normal ones
		const applies = selector => {
			const plain = selector.replace(/::?(before|after|hover|focus-visible|focus-within|focus|active|visited|placeholder|marker|selection|first-line|first-letter)\b/g, '')
			try { return node.matches(plain || '*') } catch (e) { return false }
		}
		const rules = new Map()
		for (const [template, line, selector, properties, text] of result.rules) {
			if (!applies(selector)) continue
			const key = template + ':' + line
			if (!rules.has(key)) rules.set(key, { template, line, selectors: [], properties, text })
			rules.get(key).selectors.push(selector)
		}
		const list = [...rules.values()]
		box.replaceChildren(heading(T('css_rules'), list.length ? T('css_rules_hint') : ''), ...(list.length ? list.map(rule => {
			const info = result.templates[rule.template]
			return el('div', { class: 'rule' },
				el('header', {}, el('code', {}, rule.selectors.join(', ')),
					el('span', {}, link(info && info.link, rule.template), ' ', el('span', { class: 'dim' }, T('line', { number: rule.line })),
						info && info.addon && info.addon !== 'XenForo' ? el('span', { class: 'dim' }, ' · ' + info.addon) : null)),
				el('pre', { class: 'code' }, rule.text.trim()),
				rule.properties.some(p => result.properties[p]) ? el('footer', {}, el('span', { class: 'dim' }, T('style_properties')),
					rule.properties.filter(p => result.properties[p]).map(p => link(result.properties[p].link, result.properties[p].title))) : null)
		}) : [el('p', { class: 'dim' }, T('no_rules'))]))
	}

	const select = node => { current = node; show('part') }
	if (canPick) addTab('part', T('tab_part'), drawPart)

	// ---------------------------------------------------------------- tab: PHP classes

	const filterable = (placeholder, items, draw) => {
		const list = el('div')
		const input = el('input', { type: 'search', class: 'filter', placeholder, 'aria-label': placeholder })
		const update = () => {
			const words = input.value.toLowerCase().split(/\s+/).filter(Boolean)
			const found = items.filter(item => words.every(w => item.find.includes(w)))
			list.replaceChildren(...(found.length ? [draw(found)].flat() : [el('p', { class: 'dim' }, T('nothing_found'))]))
		}
		input.addEventListener('input', update)
		update()
		return [input, list]
	}
	const classLink = name => data.classLink ? el('a', { href: data.classLink.replace('CLASS', () => encodeURIComponent(name)), target: '_blank' }, el('code', {}, name)) : el('code', {}, name)

	if (data.parts.php) {
		addTab('php', T('tab_php'), () => {
			const page = data.page || {}
			const items = (data.classes || []).map(c => ({ ...c, find: (c.class + ' ' + c.addon + ' ' + c.short + ' ' + T('kind_' + c.kind)).toLowerCase() }))
			return [
				page.controller ? el('div', {}, heading(T('this_page')), el('table', {}, el('tbody', {},
					el('tr', {}, el('th', {}, T('controller')), el('td', {}, classLink(page.controller), '::', el('code', {}, page.action + '()'))),
					page.view ? el('tr', {}, el('th', {}, T('view')), el('td', {}, el('code', {}, page.view))) : null,
					page.template ? el('tr', {}, el('th', {}, T('template')), el('td', {}, el('code', {}, page.template.replace(/^public:/, '')))) : null))) : null,
				heading(T('classes_used'), T('classes_used_hint')),
				...filterable(T('filter_classes'), items, found => {
					const parts = []
					let kind = null
					let rows
					for (const c of found) {
						if (c.kind !== kind) {
							kind = c.kind
							rows = el('ul', { class: 'plain' })
							parts.push(heading(T('kind_' + kind)), rows)
						}
						rows.append(el('li', {}, classLink(c.class), ' ', copyButton(c.short || c.class), c.short ? [' ', el('span', { class: 'dim' }, c.short)] : null,
							el('div', { class: 'dim' }, el('code', {}, c.file), ' · ' + c.addon,
								c.extends ? ' · ' + T('extends', { name: c.extends }) : '',
								c.by.length ? ' · ' + T('extended_by', { addons: [...new Set(c.by)].join(', ') }) : '')))
					}
					return parts
				}),
			]
		})
	}

	// ---------------------------------------------------------------- tab: templates

	if (data.parts.templates) {
		addTab('templates', T('tab_templates'), () => {
			const items = Object.keys(data.templates || {}).map(name => ({ name, info: data.templates[name], find: (name + ' ' + data.templates[name].addon).toLowerCase() }))
			return [heading(T('templates_used'), T('templates_used_hint')), ...filterable(T('filter_templates'), items, found => el('ul', { class: 'plain' }, found.map(i => templateRow(i.name, i.info))))]
		})
	}

	// ---------------------------------------------------------------- tab: speed

	if (data.parts.speed && data.speed) {
		addTab('speed', T('tab_speed'), () => {
			const s = data.speed
			const most = Math.max(...s.addons.map(a => a.total), 0.000001)
			return [
				el('div', { class: 'facts' },
					el('span', {}, el('b', {}, ms(s.total)), T('fact_total')),
					el('span', {}, el('b', {}, number(s.queries, 0)), T('fact_queries', { time: ms(s.db) })),
					el('span', {}, el('b', {}, number(s.memory / 1048576, 1) + ' MB'), T('fact_memory'))),
				el('div', { class: 'scroll' }, el('table', {},
					el('thead', {}, el('tr', {}, el('th', {}, T('addon')), el('th', { class: 'n' }, T('queries')), el('th', { class: 'n' }, T('time_queries')),
						el('th', { class: 'n' }, T('time_templates')), el('th', { class: 'n' }, T('time_listeners')), el('th', { class: 'n' }, T('time_total')), el('th'))),
					el('tbody', {}, s.addons.filter(a => a.queries || a.total >= 0.000005).map(a => el('tr', {}, el('td', {}, a.title), el('td', { class: 'n' }, number(a.queries, 0)), el('td', { class: 'n' }, ms(a.db)),
						el('td', { class: 'n' }, ms(a.templates)), el('td', { class: 'n' }, ms(a.listeners)), el('td', { class: 'n' }, ms(a.total)),
						el('td', {}, el('div', { class: 'meter' }, el('i', { style: 'width:' + (a.total / most * 100).toFixed(1) + '%' })))))))),
				el('p', { class: 'dim', style: 'margin-top:8px' }, T('speed_note')),
				s.repeated.length ? [heading(T('repeated'), T('repeated_hint')), el('ul', { class: 'plain' }, s.repeated.map(q => el('li', {}, el('span', { class: 'tag' }, T('times', { number: q.times })), ' ', el('code', {}, q.text))))] : null,
				heading(T('slowest')),
				el('ul', { class: 'plain' }, s.slowest.map(q => el('li', {}, el('span', { class: 'tag' }, ms(q.time)), ' ', el('span', { class: 'dim' }, (s.addons.find(a => a.id === q.owner) || {}).title || q.owner), el('br'), el('code', {}, q.text)))),
			].flat().filter(Boolean)
		})
	}

	bar.append(el('span', { class: 'space' }), el('button', { type: 'button', onclick: () => { setPicking(false); setCookie(false); location.reload() } }, T('close')))
	root.append(panel)

	// ---------------------------------------------------------------- height

	const setHeight = height => {
		height = Math.round(Math.max(120, Math.min(height, innerHeight * 0.85)))
		panel.style.height = height + 'px'
		document.body.style.paddingBottom = height + 'px'
		store.set('height', height)
	}
	setHeight(+store.get('height') || Math.min(340, innerHeight * 0.45))
	addEventListener('resize', () => setHeight(panel.offsetHeight))
	const grip = panel.querySelector('.grip')
	grip.addEventListener('pointerdown', event => {
		grip.setPointerCapture(event.pointerId)
		const move = e => setHeight(innerHeight - e.clientY)
		grip.addEventListener('pointermove', move)
		grip.addEventListener('lostpointercapture', () => grip.removeEventListener('pointermove', move), { once: true })
	})

	show(store.get('tab') || 'part')
})()
