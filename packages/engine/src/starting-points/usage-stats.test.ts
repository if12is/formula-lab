import { describe, expect, it } from 'vitest';
import { summariseUsage, type ReportedAmount } from './usage-stats';

const one = (v: string): ReportedAmount => ({ low: v, high: v, central: v });
const range = (low: string, high: string): ReportedAmount => ({ low, high, central: null });

describe('summariseUsage (hand-computed)', () => {
  it('odd count: 1, 3, 2 -> min 1, median 2, max 3', () => {
    expect(summariseUsage([one('1'), one('3'), one('2')])).toEqual({ records: 3, min: '1', median: '2', max: '3' });
  });

  it('even count: 1, 2, 4, 10 -> median is (2 + 4) / 2 = 3', () => {
    expect(summariseUsage([one('10'), one('1'), one('4'), one('2')])).toEqual({ records: 4, min: '1', median: '3', max: '10' });
  });

  it('ranges: [1,3] point 2, [2,6] point 4, single 5 -> min 1, median 4, max 6', () => {
    expect(summariseUsage([range('1', '3'), range('2', '6'), one('5')])).toEqual({ records: 3, min: '1', median: '4', max: '6' });
  });

  it('exact decimals with no float drift: 0.1 and 0.2 -> median 0.15', () => {
    expect(summariseUsage([one('0.2'), one('0.1')])).toEqual({ records: 2, min: '0.1', median: '0.15', max: '0.2' });
  });

  it('no records is null, not zero', () => {
    expect(summariseUsage([])).toBeNull();
  });
});
