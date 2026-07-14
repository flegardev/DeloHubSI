import { describe, expect, it } from 'vitest'
import { employerStatusTransitions } from '../applications'

describe('employer application transitions', () => {
  it('mirrors the server workflow and keeps terminal states closed', () => {
    expect(employerStatusTransitions.submitted).toEqual(['reviewing', 'rejected'])
    expect(employerStatusTransitions.reviewing).toEqual(['shortlisted', 'rejected'])
    expect(employerStatusTransitions.shortlisted).toEqual(['interview', 'rejected'])
    expect(employerStatusTransitions.interview).toEqual(['offer', 'rejected'])
    expect(employerStatusTransitions.offer).toEqual(['hired', 'rejected'])
    expect(employerStatusTransitions.hired).toEqual([])
    expect(employerStatusTransitions.rejected).toEqual([])
    expect(employerStatusTransitions.withdrawn).toEqual([])
  })
})
