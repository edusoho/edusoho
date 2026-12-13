const fs = require('fs');
const path = require('path');
const assert = require('chai').assert;

describe('item-bank-exercise/assessment/add/TestPaperTable', function() {
  const componentPath = path.join(
    process.cwd(),
    'app/Resources/static-src/app/js/item-bank-exercise/assessment/add/TestPaperTable.vue'
  );

  it('uses pagination pageSize instead of a hard-coded limit when loading assessment exercises', function() {
    const source = fs.readFileSync(componentPath, 'utf8');

    assert.notInclude(source, 'limit: 20,');
    assert.include(source, 'limit: params.limit || params.pageSize || this.pagination.pageSize');
    assert.include(source, ':page-size="pagination.pageSize"');
  });

  it('moves to the last valid page after deleting all items on the current page', function() {
    const source = fs.readFileSync(componentPath, 'utf8');

    assert.include(source, 'const total = Math.max(0, pager.total - deletedCount);');
    assert.include(source, 'pager.current = Math.min(pager.current, Math.max(1, Math.ceil(total / pager.pageSize)));');
    assert.include(source, 'offset: (pager.current - 1) * pager.pageSize');
    assert.include(source, 'await this.refreshAfterDelete(this.selectedRowKeys.length);');
    assert.include(source, 'await this.refreshAfterDelete(1);');
  });
});
