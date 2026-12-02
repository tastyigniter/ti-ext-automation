/*
 * Automation Editor form widget
 * Vanilla JS: conditions and actions are edited in place and saved with the rule.
 */
(function () {
    'use strict'

    class AutomationEditor {
        constructor(element) {
            this.element = element
            this.conditions = element.querySelector('[data-automation-conditions]')
            this.actions = element.querySelector('[data-automation-actions]')
            this.template = element.querySelector('[data-automation-condition-template]')
            this.counter = 0

            element.addEventListener('click', (event) => this.onClick(event))
            element.addEventListener('change', (event) => this.onChange(event))
            element.addEventListener('input', (event) => this.onInput(event))

            this.bindSorting(this.conditions)
            this.bindSorting(this.actions)

            // Actions added and condition rows re-rendered over AJAX change these lists
            new MutationObserver(() => this.refresh()).observe(this.actions, {childList: true})
            new MutationObserver(() => this.refresh()).observe(this.conditions, {childList: true})

            this.refresh()
        }

        bindSorting(container) {
            // The condition template is only rendered when the editor is not in preview mode
            if (!container || !this.template || typeof Sortable === 'undefined') {
                return
            }

            Sortable.create(container, {
                handle: '[data-automation-handle]',
                onEnd: () => this.refresh(),
            })
        }

        onClick(event) {
            const target = event.target

            if (target.closest('[data-automation-add-condition]')) {
                this.addCondition()
                return
            }

            const removeButton = target.closest('[data-automation-remove]')
            if (removeButton) {
                removeButton.closest('[data-automation-condition], [data-automation-action]').remove()
                this.refresh()
                return
            }

            if (target.closest('[data-automation-view-logs]')) {
                event.preventDefault()
                this.showLogsTab()
            }
        }

        onChange(event) {
            // Changing the attribute re-renders the row on the server (data-request on the select)
            if (event.target.matches('[data-automation-operator]')) {
                this.toggleValue(event.target)
            }

            if (event.target.matches('[data-automation-match-type]')) {
                this.refresh()
            }
        }

        onInput(event) {
            if (event.target.matches('[data-automation-picker-search]')) {
                this.filterPicker(event.target.value)
            }
        }

        addCondition() {
            const key = 'new' + Date.now().toString(36) + (this.counter++)
            const html = this.template.innerHTML.replaceAll('__key__', key)

            this.conditions.insertAdjacentHTML('beforeend', html)
            this.refresh()

            const rows = this.conditions.querySelectorAll('[data-automation-condition]')
            rows[rows.length - 1].querySelector('[data-automation-subject]').focus()
        }

        toggleValue(operatorSelect) {
            const option = operatorSelect.selectedOptions[0]
            const value = operatorSelect.closest('[data-automation-condition]').querySelector('[data-automation-value]')

            value.classList.toggle('d-none', !!option && option.hasAttribute('data-valueless'))
        }

        refresh() {
            const matchType = this.element.querySelector('[data-automation-match-type]:checked')
            const joinText = matchType && matchType.value === 'any'
                ? this.element.dataset.textOr
                : this.element.dataset.textAnd

            const conditionRows = this.conditions.querySelectorAll('[data-automation-condition]')
            conditionRows.forEach((row, index) => {
                const join = row.querySelector('[data-automation-join]')
                join.textContent = joinText
                join.classList.toggle('d-none', index === 0)
            })

            const actionCards = this.actions.querySelectorAll('[data-automation-action]')
            actionCards.forEach((card, index) => {
                card.querySelector('[data-automation-action-number]').textContent = index + 1
            })

            this.toggleEmpty('[data-automation-conditions-empty]', conditionRows.length)
            this.toggleEmpty('[data-automation-actions-empty]', actionCards.length)
        }

        toggleEmpty(selector, count) {
            const emptyElement = this.element.querySelector(selector)
            if (emptyElement) {
                emptyElement.classList.toggle('d-none', count > 0)
            }
        }

        filterPicker(query) {
            const needle = query.trim().toLowerCase()
            let visible = 0

            this.element.querySelectorAll('[data-automation-picker-item]').forEach((item) => {
                const matches = !needle || item.textContent.toLowerCase().includes(needle)
                item.classList.toggle('d-none', !matches)
                visible += matches ? 1 : 0
            })

            this.toggleEmpty('[data-automation-picker-empty]', visible)
        }

        showLogsTab() {
            const logsField = document.querySelector('[data-field-name="logs"]')
            const pane = logsField ? logsField.closest('.tab-pane') : null
            const tabLink = pane ? document.querySelector('[data-bs-toggle="tab"][href="#' + pane.id + '"]') : null

            if (tabLink && window.bootstrap) {
                bootstrap.Tab.getOrCreateInstance(tabLink).show()
            }
        }
    }

    function init() {
        document.querySelectorAll('[data-control="automationeditor"]').forEach((element) => {
            if (!element.automationEditor) {
                element.automationEditor = new AutomationEditor(element)
            }
        })
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init)
    } else {
        init()
    }
})()
