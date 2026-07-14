import { createPinia, setActivePinia } from 'pinia'
import { flushPromises, mount } from '@vue/test-utils'
import { createMemoryHistory, createRouter } from 'vue-router'
import { nextTick } from 'vue'
import { describe, expect, it } from 'vitest'
import AppHeader from '../AppHeader.vue'
import { useAuthStore } from '@/stores/auth'

function makeRouter() {
  return createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/', component: { template: '<main />' } },
      { path: '/student-jobs', component: { template: '<main />' } },
      { path: '/career-jobs', component: { template: '<main />' } },
      { path: '/employers', component: { template: '<main />' } },
      { path: '/candidate', component: { template: '<main />' } },
      { path: '/admin', component: { template: '<main />' } },
      { path: '/verify-email', component: { template: '<main />' } },
      { path: '/login', component: { template: '<main />' } },
      { path: '/register', component: { template: '<main />' } },
    ],
  })
}

async function mountHeader() {
  const pinia = createPinia()
  setActivePinia(pinia)
  useAuthStore().status = 'guest'
  const router = makeRouter()
  await router.push('/')
  await router.isReady()
  const host = document.createElement('div')
  document.body.append(host)
  const wrapper = mount(AppHeader, {
    attachTo: host,
    global: { plugins: [pinia, router] },
  })

  return { host, pinia, router, wrapper }
}

describe('AppHeader', () => {
  it('traps drawer focus and restores the menu trigger after Escape', async () => {
    const { host, wrapper } = await mountHeader()
    const trigger = wrapper.get('button[aria-label="Odpri meni"]')

    await trigger.trigger('click')
    await nextTick()

    const dialog = document.body.querySelector<HTMLElement>('[role="dialog"]')!
    expect(dialog).toBeTruthy()
    expect(document.body.classList.contains('has-mobile-drawer')).toBe(true)
    expect(document.activeElement).toBe(dialog.querySelector('button'))

    const focusable = Array.from(
      dialog.querySelectorAll<HTMLElement>('a[href], button:not(:disabled)'),
    )
    focusable.at(-1)!.focus()
    dialog.dispatchEvent(new KeyboardEvent('keydown', { key: 'Tab', bubbles: true }))
    expect(document.activeElement).toBe(focusable[0])

    window.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }))
    await nextTick()
    await flushPromises()

    expect(document.body.querySelector('[role="dialog"]')).toBeNull()
    expect(document.body.classList.contains('has-mobile-drawer')).toBe(false)
    expect(document.activeElement).toBe(trigger.element)

    wrapper.unmount()
    host.remove()
  })

  it('closes the drawer and unlocks the page after navigation', async () => {
    const { host, router, wrapper } = await mountHeader()

    await wrapper.get('button[aria-label="Odpri meni"]').trigger('click')
    await nextTick()
    await router.push('/student-jobs')
    await flushPromises()
    await new Promise((resolve) => window.setTimeout(resolve, 250))

    expect(document.body.querySelector('[role="dialog"]')).toBeNull()
    expect(document.body.classList.contains('has-mobile-drawer')).toBe(false)

    wrapper.unmount()
    host.remove()
  })
})
