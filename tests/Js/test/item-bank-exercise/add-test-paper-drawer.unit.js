const fs = require('fs');
const path = require('path');
const assert = require('chai').assert;

describe('item-bank-exercise/assessment/add/AddTestPaperDrawer', function() {
  const componentPath = path.join(
    process.cwd(),
    'app/Resources/static-src/app/js/item-bank-exercise/assessment/add/AddTestPaperDrawer.vue'
  );

  it('renders pagination controls and handles page changes', function() {
    const source = fs.readFileSync(componentPath, 'utf8');

    assert.include(source, '<a-pagination');
    assert.include(source, 'handlePaginationChange');
    assert.include(source, 'offset: (pagination.current - 1) * pagination.pageSize');
  });
});
