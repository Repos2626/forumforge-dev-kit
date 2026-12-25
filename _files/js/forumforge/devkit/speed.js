/* Developer kit: measures pages for the speed checker in the admin panel */
(() => {
	'use strict'

	const start = () => {
		const root = document.querySelector('.js-ffdkSpeed')
		if (!root) return
		const text = JSON.parse(document.querySelector('.js-ffdkText').textContent)
		const button = root.querySelector('.js-ffdkStart')
		const status = root.querySelector('.js-ffdkStatus')
		const results = document.querySelector('.js-ffdkResults')
		let language
		try { language = Intl.getCanonicalLocales(document.documentElement.lang)[0] } catch (e) {}
		const readable = address => { try { return decodeURI(address) } catch (e) { return address } }
		const keys = ['queries', 'db', 'templates', 'listeners', 'total']

		const fill = (phrase, values) => Object.keys(values).reduce((t, key) => t.replaceAll('{' + key + '}', () => values[key]), phrase)
		const number = (value, digits) => value.toLocaleString(language, { minimumFractionDigits: digits, maximumFractionDigits: digits })
		const show = (key, value) => key === 'queries' ? number(value, value % 1 ? 1 : 0) : number(value * 1000, 1) + ' ms'
		const middle = list => { const s = [...list].sort((a, b) => a - b); const m = s.length >> 1; return s.length % 2 ? s[m] : (s[m - 1] + s[m]) / 2 }
		const node = (tag, cls, content) => { const n = document.createElement(tag); if (cls) n.className = cls; if (content !== undefined) n.textContent = content; return n }

		const measure = async url => {
			const response = await fetch(url, { headers: { 'X-Ffdk-Speed': '1' }, credentials: 'same-origin', cache: 'no-store' })
			const data = await response.json()
			if (!data.speed) throw new Error()
			return data.speed
		}

		// the middle value of all rounds, so that one slow round doesn't count
		const combine = rounds => {
			const addOns = {}
			rounds.forEach(r => r.addons.forEach(a => { addOns[a.id] = a.title }))
			const rows = Object.keys(addOns).map(id => {
				const row = { id, title: addOns[id] }
				keys.forEach(key => { row[key] = middle(rounds.map(r => (r.addons.find(a => a.id === id) || {})[key] || 0)) })
				return row
			})
			return { rows, total: middle(rounds.map(r => r.total)), queries: middle(rounds.map(r => r.queries)) }
		}

		const table = (title, summary, rows) => {
			rows = rows.filter(r => r.queries || r.total >= 0.00005).sort((a, b) => (b.id === 'XF') - (a.id === 'XF') || b.total - a.total)
			const block = node('div', 'block')
			const container = block.appendChild(node('div', 'block-container'))
			const header = container.appendChild(node('h2', 'block-header', title))
			if (summary) header.append(node('span', 'block-desc', summary))
			const list = container.appendChild(node('div', 'block-body ffdkTable')).appendChild(node('table', 'dataList-table'))
			const head = list.appendChild(node('thead')).appendChild(node('tr', 'dataList-row dataList-row--header'))
			head.append(node('th', 'dataList-cell', text.addon), ...keys.map(key => node('th', 'dataList-cell ffdkNumber', text[key])))
			const body = list.appendChild(node('tbody'))
			rows.forEach(row => {
				const line = body.appendChild(node('tr', 'dataList-row dataList-row--noHover'))
				line.append(node('td', 'dataList-cell', row.title), ...keys.map(key => node('td', 'dataList-cell ffdkNumber', show(key, row[key]))))
			})
			return block
		}

		button.addEventListener('click', async () => {
			const pages = root.querySelector('.js-ffdkPages').value.split('\n').map(p => p.trim()).filter(Boolean).slice(0, 20)
			const rounds = Math.max(1, Math.min(20, parseInt(root.querySelector('.js-ffdkRounds').value, 10) || 5))
			button.disabled = true
			results.replaceChildren()
			const all = []
			let step = 0
			for (const [index, page] of pages.entries()) {
				step = index * rounds
				let url
				try { url = new URL(page, location.href) } catch (e) {}
				if (!url || url.origin !== location.origin) {
					results.append(node('div', 'blockMessage blockMessage--error', fill(text.otherSite, { page })))
					continue
				}
				const measured = []
				try {
					// the first visit fills caches and isn't counted
					await measure(url)
					for (let i = 0; i < rounds; i++) {
						status.textContent = fill(text.measuring, { number: ++step, total: pages.length * rounds })
						measured.push(await measure(url))
					}
				} catch (e) {
					results.append(node('div', 'blockMessage blockMessage--error', fill(text.failed, { page })))
					continue
				}
				const result = combine(measured)
				all.push(result)
				results.append(table(readable(url.pathname + url.search), fill(text.summary, { time: show('total', result.total), queries: number(result.queries, 0) }), result.rows))
			}
			if (all.length > 1) {
				const rows = {}
				all.forEach(r => r.rows.forEach(row => {
					rows[row.id] = rows[row.id] || { id: row.id, title: row.title, queries: 0, db: 0, templates: 0, listeners: 0, total: 0 }
					keys.forEach(key => { rows[row.id][key] += row[key] / all.length })
				}))
				results.prepend(table(text.all, '', Object.values(rows)))
			}
			if (all.length) results.append(node('div', 'block-outer', text.note))
			status.textContent = all.length ? text.done : ''
			button.disabled = false
		})
	}
	document.readyState === 'loading' ? document.addEventListener('DOMContentLoaded', start) : start()
})()
