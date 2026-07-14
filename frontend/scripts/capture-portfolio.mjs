import { mkdir, rm, stat } from 'node:fs/promises'
import path from 'node:path'
import { fileURLToPath } from 'node:url'
import { chromium, expect as playwrightExpect } from '@playwright/test'

const baseURL = process.env.PLAYWRIGHT_BASE_URL ?? 'http://127.0.0.1:8080'
const expect = playwrightExpect.configure({ timeout: 30_000 })
const demoPassword = 'DemoPass123!'
const scriptDirectory = path.dirname(fileURLToPath(import.meta.url))
const repositoryRoot = path.resolve(scriptDirectory, '..', '..')
const screenshotDirectory = path.join(repositoryRoot, 'docs', 'screenshots')
const demoDirectory = path.join(repositoryRoot, 'docs', 'demo')
const videoTempDirectory = path.join(demoDirectory, '.capture')
const videoPath = path.join(demoDirectory, 'delohub-si-demo.webm')

const screenshots = {
  home: path.join(screenshotDirectory, 'home-desktop.png'),
  careers: path.join(screenshotDirectory, 'career-jobs.png'),
  candidate: path.join(screenshotDirectory, 'candidate-dashboard.png'),
  employer: path.join(screenshotDirectory, 'employer-analytics.png'),
  admin: path.join(screenshotDirectory, 'admin-operations.png'),
  mobile: path.join(screenshotDirectory, 'home-mobile.png'),
}

function monitorBrowser(page) {
  const errors = []

  page.on('pageerror', (error) => errors.push(`page: ${error.message}`))
  page.on('console', (message) => {
    if (message.type() === 'error') errors.push(`console: ${message.text()}`)
  })

  return {
    assertClean(scene) {
      if (errors.length === 0) return
      throw new Error(`${scene} emitted browser errors:\n${errors.join('\n')}`)
    },
  }
}

async function settle(page) {
  await page.evaluate(async () => {
    await document.fonts.ready
  })
  await page.waitForTimeout(500)
}

async function capture(page, destination, scene) {
  await settle(page)
  await page.screenshot({ path: destination, fullPage: false })
  console.log(`Captured ${scene}: ${path.relative(repositoryRoot, destination)}`)
}

async function frameBelowHeader(locator) {
  await locator.evaluate((element) => {
    const top = element.getBoundingClientRect().top + window.scrollY - 96
    window.scrollTo({ top: Math.max(0, top), behavior: 'instant' })
  })
}

async function loginAs(page, email, destination) {
  await page.goto(`${baseURL}/login?redirect=${encodeURIComponent(destination)}`)
  await expect(page.getByRole('heading', { name: 'Prijavite se v DeloHub.' })).toBeVisible()
  await page.getByLabel('E-poštni naslov').fill(email)
  await page.getByLabel('Geslo', { exact: true }).fill(demoPassword)

  const loginResponse = page.waitForResponse(
    (response) =>
      response.url().endsWith('/api/v1/auth/login') && response.request().method() === 'POST',
  )
  await page.getByRole('button', { name: 'Prijava', exact: true }).click()
  const response = await loginResponse

  if (response.status() !== 200) {
    throw new Error(`Demo login for ${email} returned HTTP ${response.status()}`)
  }

  await expect(page).toHaveURL(new RegExp(`${destination.replace('/', '\\/')}$`), {
    timeout: 30_000,
  })
}

async function logout(page) {
  const logoutResponse = page.waitForResponse(
    (response) =>
      response.url().endsWith('/api/v1/auth/logout') && response.request().method() === 'POST',
  )
  await page.getByRole('button', { name: 'Odjava', exact: true }).click()
  const response = await logoutResponse

  if (response.status() !== 200) {
    throw new Error(`Demo logout returned HTTP ${response.status()}`)
  }

  await expect(
    page.locator('header').getByRole('link', { name: 'Prijava', exact: true }),
  ).toBeVisible()
}

async function verifyHealth() {
  const response = await fetch(`${baseURL}/api/v1/health`)
  if (!response.ok) throw new Error(`Health endpoint returned HTTP ${response.status}`)

  const payload = await response.json()
  const health = payload.data ?? payload
  if (health.status !== 'ok') {
    throw new Error(`Health endpoint did not report ok: ${JSON.stringify(payload)}`)
  }
}

async function run() {
  await mkdir(screenshotDirectory, { recursive: true })
  await mkdir(demoDirectory, { recursive: true })
  await Promise.all([
    ...Object.values(screenshots).map((destination) => rm(destination, { force: true })),
    rm(videoPath, { force: true }),
    rm(videoTempDirectory, { recursive: true, force: true }),
  ])
  await mkdir(videoTempDirectory, { recursive: true })

  await verifyHealth()

  const browser = await chromium.launch({ headless: true })
  const context = await browser.newContext({
    baseURL,
    locale: 'sl-SI',
    viewport: { width: 1440, height: 960 },
    recordVideo: { dir: videoTempDirectory, size: { width: 1280, height: 720 } },
  })
  const page = await context.newPage()
  const browserMonitor = monitorBrowser(page)
  const recordedVideo = page.video()

  try {
    await page.goto(baseURL)
    await expect(page.getByRole('heading', { level: 1 })).toContainText('Delo, ki ti ustreza.')
    await capture(page, screenshots.home, 'desktop home')

    const jobsResponse = page.waitForResponse(
      (response) => response.url().includes('/api/v1/jobs') && response.status() === 200,
    )
    await page.getByRole('link', { name: 'Karierne zaposlitve', exact: true }).first().click()
    await jobsResponse
    await expect(page.getByText('Backend PHP razvijalec', { exact: true }).first()).toBeVisible()
    await capture(page, screenshots.careers, 'career listings')

    await loginAs(page, 'candidate@demo.delohub.si', '/candidate')
    await expect(page.getByRole('heading', { level: 1 })).toContainText('Luka Novak')
    await expect(page.getByText('Varnostno preverjen', { exact: true })).toBeVisible()
    await page.evaluate(() => window.scrollTo({ top: 0, behavior: 'instant' }))
    await capture(page, screenshots.candidate, 'candidate dashboard')
    await logout(page)

    await loginAs(page, 'employer@demo.delohub.si', '/employers')
    await expect(page.getByRole('heading', { level: 1 })).toContainText('Maja Kovač')
    const jobCard = page.locator('article').filter({ hasText: 'Backend PHP razvijalec' }).last()
    await expect(jobCard.getByRole('button', { name: 'Analitika', exact: true })).toBeVisible()
    await jobCard.getByRole('button', { name: 'Analitika', exact: true }).click()
    const activityHeading = page.getByRole('heading', { name: 'Dnevna aktivnost' })
    await expect(activityHeading).toBeVisible()
    const analyticsPanel = activityHeading.locator(
      'xpath=ancestor::section[contains(@class, "overflow-hidden")]',
    )
    await frameBelowHeader(analyticsPanel)
    await capture(page, screenshots.employer, 'employer analytics')
    await logout(page)

    await loginAs(page, 'admin@demo.delohub.si', '/admin')
    await expect(page.getByRole('heading', { level: 1 })).toHaveText('Moderiranje brez slepih peg.')
    await page.getByRole('tab', { name: 'Operativno upravljanje' }).click()
    const operationsHeading = page.getByRole('heading', { name: 'Pregled sumljivih vsebin' })
    await expect(operationsHeading).toBeVisible()
    await expect(
      page.getByText('Predstavitvena prijava za prikaz administrativnega postopka pregleda.'),
    ).toBeVisible()
    await frameBelowHeader(operationsHeading.locator('xpath=ancestor::section[1]'))
    await capture(page, screenshots.admin, 'administrator operations')
    await logout(page)

    browserMonitor.assertClean('Recorded desktop flow')
  } finally {
    await context.close()
    if (recordedVideo) await recordedVideo.saveAs(videoPath)
    await rm(videoTempDirectory, { recursive: true, force: true })
    await browser.close()
  }

  const mobileBrowser = await chromium.launch({ headless: true })
  const mobileContext = await mobileBrowser.newContext({
    baseURL,
    locale: 'sl-SI',
    viewport: { width: 390, height: 844 },
  })
  const mobilePage = await mobileContext.newPage()
  const mobileMonitor = monitorBrowser(mobilePage)

  try {
    await mobilePage.goto(baseURL)
    await expect(mobilePage.getByRole('heading', { level: 1 })).toContainText(
      'Delo, ki ti ustreza.',
    )
    await mobilePage.getByRole('button', { name: 'Odpri meni' }).click()
    const navigation = mobilePage.getByRole('navigation', { name: 'Mobilna navigacija' })
    await expect(navigation).toBeVisible()
    await expect(navigation.getByRole('link', { name: 'Študentska dela' })).toBeVisible()
    await expect
      .poll(() =>
        mobilePage.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1),
      )
      .toBe(true)
    await capture(mobilePage, screenshots.mobile, 'mobile home')
    mobileMonitor.assertClean('Mobile flow')
  } finally {
    await mobileContext.close()
    await mobileBrowser.close()
  }

  const artifacts = [...Object.values(screenshots), videoPath]
  for (const artifact of artifacts) {
    const metadata = await stat(artifact)
    if (metadata.size === 0) throw new Error(`${artifact} is empty`)
    console.log(`${path.relative(repositoryRoot, artifact)}: ${metadata.size} bytes`)
  }
}

run().catch((error) => {
  console.error(error instanceof Error ? error.stack : error)
  process.exitCode = 1
})
