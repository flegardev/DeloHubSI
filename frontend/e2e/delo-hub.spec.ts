import { expect, test, type Page } from '@playwright/test'

const demoPassword = 'DemoPass123!'

function captureBrowserErrors(page: Page): string[] {
  const errors: string[] = []

  page.on('pageerror', (error) => errors.push(`page: ${error.message}`))
  page.on('console', (message) => {
    if (message.type() === 'error') errors.push(`console: ${message.text()}`)
  })

  return errors
}

async function loginAs(page: Page, email: string, destination: string): Promise<void> {
  await page.goto(`/login?redirect=${encodeURIComponent(destination)}`)
  await page.getByLabel('E-poštni naslov').fill(email)
  await page.getByLabel('Geslo', { exact: true }).fill(demoPassword)
  const loginResponse = page.waitForResponse(
    (response) =>
      response.url().endsWith('/api/v1/auth/login') && response.request().method() === 'POST',
  )
  await page.getByRole('button', { name: 'Prijava', exact: true }).click()
  expect((await loginResponse).status()).toBe(200)
  await expect(page).toHaveURL(new RegExp(`${destination.replace('/', '\\/')}$`), {
    timeout: 20_000,
  })
}

async function logout(page: Page): Promise<void> {
  const logoutResponse = page.waitForResponse(
    (response) =>
      response.url().endsWith('/api/v1/auth/logout') && response.request().method() === 'POST',
  )
  await page.getByRole('button', { name: 'Odjava', exact: true }).click()
  expect((await logoutResponse).status()).toBe(200)
  await expect(
    page.locator('header').getByRole('link', { name: 'Prijava', exact: true }),
  ).toBeVisible()
}

test('public discovery renders real jobs and switches locale', async ({ page }) => {
  const browserErrors = captureBrowserErrors(page)
  await page.goto('/')

  await expect(page.getByRole('heading', { level: 1 })).toContainText('Delo, ki ti ustreza.')

  await page.getByRole('button', { name: 'Angleščina', exact: true }).click()
  await expect(page.locator('html')).toHaveAttribute('lang', 'en')
  await expect(page.getByRole('heading', { level: 1 })).toContainText('Work that fits you.')

  const jobsResponse = page.waitForResponse(
    (response) => response.url().includes('/api/v1/jobs') && response.status() === 200,
  )
  await page.goto('/career-jobs')
  await jobsResponse
  await expect(page.getByText('Backend PHP razvijalec', { exact: true }).first()).toBeVisible()
  const firstJobLink = page.locator('a[href^="/jobs/"]').first()
  await expect(firstJobLink).toBeVisible()
  await firstJobLink.click()
  await expect(page).toHaveURL(/\/jobs\/[a-z0-9-]+$/)
  await expect(page.locator('main h1')).toBeVisible()
  expect(browserErrors, browserErrors.join('\n')).toEqual([])
})

test('candidate sees clean resume, application conversation, and privacy controls', async ({
  page,
}) => {
  const browserErrors = captureBrowserErrors(page)

  await loginAs(page, 'candidate@demo.delohub.si', '/candidate')
  await expect(page.getByRole('heading', { level: 1 })).toContainText('Luka Novak')
  await expect(page.getByRole('heading', { name: 'Življenjepisi' })).toBeVisible()
  await expect(page.getByText('Varnostno preverjen', { exact: true })).toBeVisible()
  await expect(page.getByRole('heading', { name: 'Vaši podatki in pravice' })).toBeVisible()

  await page.getByRole('button', { name: /^Alpska Koda d\.o\.o\. Backend PHP razvijalec/ }).click()
  await expect(page.getByRole('heading', { name: 'Pogovor o prijavi' })).toBeVisible()
  await expect(
    page.getByText('Hvala za prijavo. Ali ste na voljo za kratek uvodni pogovor?'),
  ).toBeVisible()
  await logout(page)
  expect(browserErrors, browserErrors.join('\n')).toEqual([])
})

test('employer sees analytics and the seeded applicant pipeline', async ({ page }) => {
  const browserErrors = captureBrowserErrors(page)

  await loginAs(page, 'employer@demo.delohub.si', '/employers')
  await expect(page.getByRole('heading', { level: 1 })).toContainText('Maja Kovač')

  const jobCard = page.locator('article').filter({ hasText: 'Backend PHP razvijalec' }).last()
  await expect(jobCard.getByRole('button', { name: 'Podvoji', exact: true })).toBeVisible()
  await jobCard.getByRole('button', { name: 'Analitika', exact: true }).click()
  await expect(page.getByRole('heading', { name: 'Dnevna aktivnost' })).toBeVisible()

  const applicationsResponse = page.waitForResponse(
    (response) =>
      response.url().includes('/api/v1/employer/jobs/') &&
      response.url().endsWith('/applications') &&
      response.status() === 200,
  )
  await jobCard.getByRole('button', { name: /Prijave/ }).click()
  await applicationsResponse
  await expect(page.getByText('Luka Novak (demo)', { exact: true })).toBeVisible()
  await page.getByRole('button', { name: /Luka Novak \(demo\)/ }).click()
  await expect(page.getByRole('heading', { name: 'Pogovor o prijavi' })).toBeVisible()
  await expect(page.getByRole('button', { name: 'Prenesi življenjepis' })).toBeEnabled()
  await logout(page)
  expect(browserErrors, browserErrors.join('\n')).toEqual([])
})

test('administrator can inspect reports and system health', async ({ page }) => {
  const browserErrors = captureBrowserErrors(page)

  await loginAs(page, 'admin@demo.delohub.si', '/admin')
  await expect(page.getByRole('heading', { level: 1 })).toHaveText('Moderiranje brez slepih peg.')

  await page.getByRole('tab', { name: 'Operativno upravljanje' }).click()
  await expect(page.getByRole('heading', { name: 'Pregled sumljivih vsebin' })).toBeVisible()
  await expect(
    page.getByText('Predstavitvena prijava za prikaz administrativnega postopka pregleda.'),
  ).toBeVisible()

  await page.getByRole('tab', { name: 'Stanje sistema' }).click()
  await expect(page.getByRole('heading', { name: 'Odvisnosti, vrste in neuspehi' })).toBeVisible()
  await expect(page.getByText('Sistem deluje normalno', { exact: true })).toBeVisible()
  await logout(page)
  expect(browserErrors, browserErrors.join('\n')).toEqual([])
})

test('mobile navigation is accessible without horizontal overflow', async ({ page }) => {
  const browserErrors = captureBrowserErrors(page)
  await page.setViewportSize({ width: 390, height: 844 })
  await page.goto('/')

  await page.getByRole('button', { name: 'Odpri meni' }).click()
  const mobileNavigation = page.getByRole('navigation', { name: 'Mobilna navigacija' })
  await expect(mobileNavigation).toBeVisible()
  await expect(mobileNavigation.getByRole('link', { name: 'Študentska dela' })).toBeVisible()
  await expect
    .poll(() => page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1))
    .toBe(true)
  expect(browserErrors, browserErrors.join('\n')).toEqual([])
})

test('discovery recovers from a failed request and survives browser navigation', async ({
  page,
}) => {
  const browserErrors = captureBrowserErrors(page)
  let failNextJobsRequest = true

  await page.route('**/api/v1/jobs*', async (route) => {
    const requestUrl = new URL(route.request().url())
    if (requestUrl.pathname.endsWith('/jobs') && failNextJobsRequest) {
      failNextJobsRequest = false
      await route.abort('failed')
      return
    }
    await route.continue()
  })

  await page.goto('/career-jobs')
  await expect(page.getByRole('button', { name: 'Poskusi znova', exact: true })).toBeVisible()
  await page.getByRole('button', { name: 'Poskusi znova', exact: true }).click()
  await expect(page.getByText('Backend PHP razvijalec', { exact: true }).first()).toBeVisible()

  await page.locator('a[href^="/jobs/"]').first().click()
  await expect(page).toHaveURL(/\/jobs\/[a-z0-9-]+$/)
  await page.goBack()
  await expect(page.getByText('Backend PHP razvijalec', { exact: true }).first()).toBeVisible()
  await page.reload()
  await expect(page.getByText('Backend PHP razvijalec', { exact: true }).first()).toBeVisible()
  const unexpectedBrowserErrors = browserErrors.filter(
    (error) => !error.includes('net::ERR_FAILED'),
  )
  expect(browserErrors.some((error) => error.includes('net::ERR_FAILED'))).toBe(true)
  expect(unexpectedBrowserErrors, unexpectedBrowserErrors.join('\n')).toEqual([])
})

test('key surfaces remain keyboard-usable and overflow-free across breakpoints', async ({
  page,
}) => {
  const browserErrors = captureBrowserErrors(page)
  await page.emulateMedia({ reducedMotion: 'reduce' })

  for (const viewport of [
    { width: 320, height: 720 },
    { width: 768, height: 900 },
    { width: 1024, height: 900 },
    { width: 1440, height: 960 },
  ]) {
    await page.setViewportSize(viewport)
    for (const path of ['/', '/career-jobs', '/jobs/backend-php-razvijalec']) {
      await page.goto(path)
      await expect(page.locator('main h1')).toBeVisible()
      await expect
        .poll(
          () =>
            page.evaluate(() => {
              const viewportWidth = window.innerWidth
              const documentWidth = document.documentElement.scrollWidth

              if (documentWidth <= viewportWidth + 1) return null

              const overflowingElements = [...document.querySelectorAll<HTMLElement>('*')]
                .map((element) => {
                  const bounds = element.getBoundingClientRect()

                  return {
                    element: [
                      element.tagName.toLowerCase(),
                      element.id ? `#${element.id}` : '',
                      ...element.classList
                        .toString()
                        .split(/\s+/)
                        .filter(Boolean)
                        .map((name) => `.${name}`),
                    ].join(''),
                    left: Math.round(bounds.left),
                    right: Math.round(bounds.right),
                    width: Math.round(bounds.width),
                  }
                })
                .filter(({ left, right }) => left < -1 || right > viewportWidth + 1)
                .slice(0, 8)

              return { documentWidth, viewportWidth, overflowingElements }
            }),
          { message: `Expected ${path} to fit a ${viewport.width}px viewport` },
        )
        .toBeNull()
    }
  }

  await page.setViewportSize({ width: 1280, height: 900 })
  await loginAs(page, 'admin@demo.delohub.si', '/admin')
  const companiesTab = page.getByRole('tab', { name: 'Preverjanje podjetij' })
  await companiesTab.focus()
  await companiesTab.press('ArrowRight')
  await expect(page.getByRole('tab', { name: 'Moderiranje oglasov' })).toHaveAttribute(
    'aria-selected',
    'true',
  )

  await page.getByRole('tab', { name: 'Operativno upravljanje' }).click()
  const reportsTab = page.getByRole('tab', { name: 'Prijave kršitev' })
  await reportsTab.focus()
  await reportsTab.press('End')
  await expect(page.getByRole('tab', { name: 'Stanje sistema' })).toHaveAttribute(
    'aria-selected',
    'true',
  )
  await logout(page)
  expect(browserErrors, browserErrors.join('\n')).toEqual([])
})
