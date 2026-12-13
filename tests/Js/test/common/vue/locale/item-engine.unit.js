import { assert } from 'chai';
import en from 'common/vue/locale/lang/en-US';
import zhCN from 'common/vue/locale/lang/zh-CN';

describe('item engine locale question count', function() {
  it('formats English zero and singular without a plural suffix', function() {
    assert.equal(en.itemEngine.questionCount(0), '0 Question');
    assert.equal(en.itemEngine.questionCount(1), '1 Question');
  });

  it('formats English counts greater than one as plural', function() {
    assert.equal(en.itemEngine.questionCount(2), '2 Questions');
    assert.equal(en.itemEngine.Number_of_topics(2), '2 Questions in Total');
  });

  it('keeps the Chinese count format unchanged', function() {
    assert.equal(zhCN.itemEngine.questionCount(0), '0道');
    assert.equal(zhCN.itemEngine.questionCount(1), '1道');
    assert.equal(zhCN.itemEngine.questionCount(2), '2道');
    assert.equal(zhCN.itemEngine.Number_of_topics(2), '共2题');
  });
});
