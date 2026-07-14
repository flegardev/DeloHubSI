import { describe, expect, it } from 'vitest'
import router from '../index'

describe('public route foundation', () => {
  it('registers every primary DeloHub experience', () => {
    const paths = router.getRoutes().map((route) => route.path)

    expect(paths).toEqual(
      expect.arrayContaining([
        '/',
        '/student-jobs',
        '/career-jobs',
        '/jobs/:slug',
        '/employers',
        '/company-invitation',
        '/verify-email',
        '/candidate',
        '/admin',
        '/login',
        '/forgot-password',
        '/reset-password',
        '/register',
        '/privacy',
        '/terms',
      ]),
    )
  })
})
