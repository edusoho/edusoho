const assert = require('assert');
const fs = require('fs');
const vm = require('vm');

for (const entry of ['index', 'entry/index']) {
  describe('live room heartbeat ' + entry, () => {
    function createRoom(status) {
      const source = fs.readFileSync('app/Resources/static-src/app/js/liveroom/' + entry + '.js', 'utf8');
      const calls = [];
      const context = {
        localStorage: { getItem: () => null },
        $: () => ({}),
        MonitoringEvents: class {},
        DurationStorage: { get: () => 0 },
        clearInterval: () => { context.stopped = true; },
        window: { location: {} },
        Api: { courseTaskEvent: { pushEvent: request => {
          calls.push(request.data.duration);
          return calls.length === 1 ? Promise.reject({status}) :
            Promise.resolve({record: {flowSign: 'new'}, learnControl: {allowLearn: true}});
        } } }
      };
      vm.runInNewContext(source.replace(/^import .*$/gm, '').replace('new Live();', 'this.Live = Live;'), context);
      const room = Object.assign(Object.create(context.Live.prototype), {
        taskPipeCounter: 60, TASK_PIPE_INTERNAL: 60, sign: 'sample'
      });
      return {room, context, calls};
    }

    for (const status of [0, 502, 503]) {
      it('resumes on the next interval after ' + status, async () => {
        const {room, context, calls} = createRoom(status);
        room._flush();
        await new Promise(resolve => setImmediate(resolve));
        assert(!context.stopped);
        for (let tick = 0; tick < 59; tick++) room._addPipeCounter();
        assert.deepStrictEqual(calls, [60]);
        room._addPipeCounter();
        await new Promise(resolve => setImmediate(resolve));
        assert.deepStrictEqual(calls, [60, 120]);
        assert.strictEqual(room.taskPipeCounter, 0);
      });
    }

    it('retries a failed start without overlapping requests', async () => {
      const {room, calls} = createRoom(0);
      room.sign = '';
      room.taskPipeCounter = 0;
      room._flush();
      room._flush();
      await new Promise(resolve => setImmediate(resolve));
      assert.deepStrictEqual(calls, [undefined]);
      for (let tick = 0; tick < 60; tick++) room._addPipeCounter();
      await new Promise(resolve => setImmediate(resolve));
      assert.deepStrictEqual(calls, [undefined, undefined, 60]);
      assert.strictEqual(room.sign, 'new');
    });

    it('stops after permission denial', async () => {
      const {room, context} = createRoom(403);
      room._flush();
      await new Promise(resolve => setImmediate(resolve));
      assert(context.stopped);
    });
  });
}
