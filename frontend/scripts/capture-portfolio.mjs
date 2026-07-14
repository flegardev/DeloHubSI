import { copyFile, mkdir, rename, rm, stat } from 'node:fs/promises'
import path from 'node:path'
import { fileURLToPath, pathToFileURL } from 'node:url'
import { chromium, expect as playwrightExpect } from '@playwright/test'

const baseURL = process.env.PLAYWRIGHT_BASE_URL ?? 'http://127.0.0.1:8080'
const expect = playwrightExpect.configure({ timeout: 30_000 })
const demoPassword = 'DemoPass123!'
const scriptDirectory = path.dirname(fileURLToPath(import.meta.url))
const repositoryRoot = path.resolve(scriptDirectory, '..', '..')
const screenshotDirectory = path.join(repositoryRoot, 'docs', 'screenshots')
const demoDirectory = path.join(repositoryRoot, 'docs', 'demo')
const stagingDirectory = path.join(repositoryRoot, 'docs', '.portfolio-capture')
const stagingScreenshotDirectory = path.join(stagingDirectory, 'screenshots')
const videoTempDirectory = path.join(stagingDirectory, 'video-temp')
const stagedVideoPath = path.join(stagingDirectory, 'delohub-si-demo.webm')
const publishedVideoPath = path.join(demoDirectory, 'delohub-si-demo.webm')

const screenshots = {
  home: path.join(stagingScreenshotDirectory, 'home-desktop.png'),
  careers: path.join(stagingScreenshotDirectory, 'career-jobs.png'),
  jobDetail: path.join(stagingScreenshotDirectory, 'job-detail.png'),
  candidate: path.join(stagingScreenshotDirectory, 'candidate-dashboard.png'),
  employer: path.join(stagingScreenshotDirectory, 'employer-analytics.png'),
  admin: path.join(stagingScreenshotDirectory, 'admin-operations.png'),
  mobile: path.join(stagingScreenshotDirectory, 'home-mobile.png'),
}

const publishedScreenshots = {
  home: path.join(screenshotDirectory, 'home-desktop.png'),
  careers: path.join(screenshotDirectory, 'career-jobs.png'),
  jobDetail: path.join(screenshotDirectory, 'job-detail.png'),
  candidate: path.join(screenshotDirectory, 'candidate-dashboard.png'),
  employer: path.join(screenshotDirectory, 'employer-analytics.png'),
  admin: path.join(screenshotDirectory, 'admin-operations.png'),
  mobile: path.join(screenshotDirectory, 'home-mobile.png'),
}

const screenshotExpectations = [
  { key: 'home', width: 1440, height: 960 },
  { key: 'careers', width: 1440, height: 960 },
  { key: 'jobDetail', width: 1440, height: 960 },
  { key: 'candidate', width: 1440, height: 960 },
  { key: 'employer', width: 1440, height: 960 },
  { key: 'admin', width: 1440, height: 960 },
  { key: 'mobile', width: 390, height: 844 },
]

const artifactMappings = [
  ...screenshotExpectations.map(({ key }) => ({
    staged: screenshots[key],
    published: publishedScreenshots[key],
  })),
  { staged: stagedVideoPath, published: publishedVideoPath },
]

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
  console.log(`Captured ${scene}`)
}

async function pathExists(target) {
  try {
    await stat(target)
    return true
  } catch (error) {
    if (error && typeof error === 'object' && error.code === 'ENOENT') return false
    throw error
  }
}

async function recoverInterruptedPromotion(mappings) {
  for (const { published } of mappings) {
    const next = `${published}.next`
    const previous = `${published}.previous`

    if (await pathExists(previous)) {
      if (await pathExists(published)) await rm(previous, { force: true })
      else await rename(previous, published)
    }

    await rm(next, { force: true })
  }
}

async function promoteArtifacts(mappings) {
  const entries = mappings.map(({ staged, published }) => ({
    staged,
    published,
    next: `${published}.next`,
    previous: `${published}.previous`,
    hadPrevious: false,
    promoted: false,
  }))

  try {
    for (const entry of entries) {
      await rm(entry.next, { force: true })
      await rm(entry.previous, { force: true })
      await copyFile(entry.staged, entry.next)
    }
  } catch (error) {
    await Promise.all(entries.map((entry) => rm(entry.next, { force: true })))
    throw error
  }

  try {
    for (const entry of entries) {
      if (await pathExists(entry.published)) {
        await rename(entry.published, entry.previous)
        entry.hadPrevious = true
      }
    }

    for (const entry of entries) {
      await rename(entry.next, entry.published)
      entry.promoted = true
    }
  } catch (error) {
    const rollbackErrors = []

    for (const entry of entries.toReversed()) {
      try {
        if (entry.promoted) await rm(entry.published, { force: true })
        if (entry.hadPrevious) await rename(entry.previous, entry.published)
        await rm(entry.next, { force: true })
      } catch (rollbackError) {
        rollbackErrors.push(rollbackError)
      }
    }

    if (rollbackErrors.length > 0) {
      throw new AggregateError(
        rollbackErrors,
        'Portfolio artifact promotion failed and rollback was incomplete.',
        { cause: error },
      )
    }

    throw error
  }

  await Promise.all(entries.map((entry) => rm(entry.previous, { force: true })))
}

async function validateStagedArtifacts() {
  const browser = await chromium.launch({ headless: true })
  const page = await browser.newPage()

  try {
    for (const expectation of screenshotExpectations) {
      const stagedPath = screenshots[expectation.key]
      const publishedPath = publishedScreenshots[expectation.key]
      const file = await stat(stagedPath)

      if (!file.isFile() || file.size < 5_000) {
        throw new Error(`${path.relative(repositoryRoot, stagedPath)} is not a usable screenshot.`)
      }

      await page.goto(pathToFileURL(stagedPath).href)
      const image = page.locator('img')
      await image.waitFor({ state: 'visible' })
      const dimensions = await image.evaluate((element) => ({
        width: element.naturalWidth,
        height: element.naturalHeight,
      }))

      if (dimensions.width !== expectation.width || dimensions.height !== expectation.height) {
        throw new Error(
          `${path.relative(repositoryRoot, stagedPath)} is ${dimensions.width}x${dimensions.height}; expected ${expectation.width}x${expectation.height}.`,
        )
      }

      console.log(
        `${path.relative(repositoryRoot, publishedPath)}: ${file.size} bytes, ${dimensions.width}x${dimensions.height}`,
      )
    }

    const videoFile = await stat(stagedVideoPath)
    if (!videoFile.isFile() || videoFile.size < 100_000) {
      throw new Error(`${path.relative(repositoryRoot, stagedVideoPath)} is not a usable video.`)
    }

    await page.goto(pathToFileURL(stagedVideoPath).href)
    const video = page.locator('video')
    await video.waitFor({ state: 'visible' })
    const metadata = await video.evaluate(async (element) => {
      if (element.readyState < HTMLMediaElement.HAVE_METADATA) {
        await new Promise((resolve, reject) => {
          const timeout = window.setTimeout(
            () => reject(new Error('Timed out while reading video metadata.')),
            10_000,
          )
          element.addEventListener(
            'loadedmetadata',
            () => {
              window.clearTimeout(timeout)
              resolve()
            },
            { once: true },
          )
          element.addEventListener(
            'error',
            () => {
              window.clearTimeout(timeout)
              reject(new Error(element.error?.message ?? 'Video metadata could not be read.'))
            },
            { once: true },
          )
        })
      }

      return {
        duration: element.duration,
        width: element.videoWidth,
        height: element.videoHeight,
      }
    })

    if (metadata.width !== 1280 || metadata.height !== 720) {
      throw new Error(
        `${path.relative(repositoryRoot, stagedVideoPath)} is ${metadata.width}x${metadata.height}; expected 1280x720.`,
      )
    }

    if (!Number.isFinite(metadata.duration) || metadata.duration < 10 || metadata.duration > 180) {
      throw new Error(
        `${path.relative(repositoryRoot, stagedVideoPath)} has an unreasonable duration of ${metadata.duration} seconds.`,
      )
    }

    console.log(
      `${path.relative(repositoryRoot, publishedVideoPath)}: ${videoFile.size} bytes, ${metadata.width}x${metadata.height}, ${metadata.duration.toFixed(2)} seconds`,
    )
  } finally {
    await page.close()
    await browser.close()
  }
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
  await recoverInterruptedPromotion(artifactMappings)
  await mkdir(screenshotDirectory, { recursive: true })
  await mkdir(demoDirectory, { recursive: true })
  await rm(stagingDirectory, { recursive: true, force: true })
  await Promise.all([
    mkdir(stagingScreenshotDirectory, { recursive: true }),
    mkdir(videoTempDirectory, { recursive: true }),
  ])

  try {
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
    let desktopFlowCompleted = false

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

      const detailResponse = page.waitForResponse(
        (response) =>
          response.url().includes('/api/v1/jobs/backend-php-razvijalec') &&
          response.request().method() === 'GET',
      )
      await page.goto(`${baseURL}/jobs/backend-php-razvijalec`)
      const jobResponse = await detailResponse
      if (jobResponse.status() !== 200) {
        throw new Error(`Demo job detail returned HTTP ${jobResponse.status()}`)
      }
      await expect(
        page.getByRole('heading', { level: 1, name: 'Backend PHP razvijalec' }),
      ).toBeVisible()
      await expect(page.getByRole('heading', { name: 'Opis dela' })).toBeVisible()
      await capture(page, screenshots.jobDetail, 'career job detail')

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
      await expect(page.getByRole('heading', { level: 1 })).toHaveText(
        'Moderiranje brez slepih peg.',
      )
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
      desktopFlowCompleted = true
    } finally {
      await context.close()
      if (desktopFlowCompleted && recordedVideo) await recordedVideo.saveAs(stagedVideoPath)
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

    await validateStagedArtifacts()
    await promoteArtifacts(artifactMappings)
    console.log(`Published ${artifactMappings.length} validated portfolio artifacts.`)
  } finally {
    await rm(stagingDirectory, { recursive: true, force: true })
  }
}

run().catch((error) => {
  console.error(error instanceof Error ? error.stack : error)
  process.exitCode = 1
})
