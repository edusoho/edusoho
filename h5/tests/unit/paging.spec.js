/* eslint-env jest */

import { mergePagingResult } from '@/utils/paging';

describe('paging result merging', () => {
  test('stops when an API page makes no progress even if total is non-zero', () => {
    expect(
      mergePagingResult([], {
        data: [],
        paging: { total: 3 },
      }),
    ).toEqual({
      items: [],
      offset: 0,
      finished: true,
    });
  });

  test('continues with the next offset when a page adds items', () => {
    expect(
      mergePagingResult([{ id: 1 }], {
        data: [{ id: 2 }],
        paging: { total: 3 },
      }),
    ).toEqual({
      items: [{ id: 1 }, { id: 2 }],
      offset: 2,
      finished: false,
    });
  });

  test('finishes when the accumulated items reach the reported total', () => {
    expect(
      mergePagingResult([{ id: 1 }], {
        data: [{ id: 2 }],
        paging: { total: 2 },
      }),
    ).toEqual({
      items: [{ id: 1 }, { id: 2 }],
      offset: 2,
      finished: true,
    });
  });

  test('treats a malformed page as no progress', () => {
    expect(mergePagingResult([{ id: 1 }], {})).toEqual({
      items: [{ id: 1 }],
      offset: 1,
      finished: true,
    });
  });
});
