/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */
import {expect} from 'chai';
import limitSuggestions from '../../js/app/utils/limit-suggestions';

const results = (count, prefix = 'result') => Array.from({length: count}, (_, index) => `${prefix} ${index}`);

const search = (source, limit) => {
  const displayed = {sync: [], async: []};
  limitSuggestions(source, limit)(
    'demo',
    (suggestions) => displayed.sync.push(...suggestions),
    (suggestions) => displayed.async.push(...suggestions),
  );

  return displayed;
};

describe('limitSuggestions', () => {
  // [asynchronous results, limit, expected suggestions]
  const assertions = [
    [0, 30, 0],
    [5, 30, 5],
    [18, 30, 18],
    [30, 30, 30],
    [45, 30, 30],
  ];

  assertions.forEach(([count, limit, expected]) => {
    it(`returns ${expected} of ${count} asynchronous results with a limit of ${limit}`, () => {
      const displayed = search((query, sync, async) => {
        sync([]);
        async(results(count));
      }, limit);

      expect(displayed.async).to.eql(results(count).slice(0, expected));
    });
  });

  it('applies the limit to the synchronous and asynchronous results together', () => {
    const displayed = search((query, sync, async) => {
      sync(results(4, 'sync'));
      async(results(10, 'async'));
    }, 6);

    expect(displayed.sync).to.eql(results(4, 'sync'));
    expect(displayed.async).to.eql(results(2, 'async'));
  });

  it('starts with the full limit for every search', () => {
    const source = limitSuggestions((query, sync) => sync(results(5)), 3);
    const displayed = [];

    source('first', (suggestions) => displayed.push(suggestions.length));
    source('second', (suggestions) => displayed.push(suggestions.length));

    expect(displayed).to.eql([3, 3]);
  });

  it('passes the query to the source and accepts a source without results', () => {
    let receivedQuery;
    const displayed = search((query, sync) => {
      receivedQuery = query;
      sync(undefined);
    }, 30);

    expect(receivedQuery).to.equal('demo');
    expect(displayed).to.eql({sync: [], async: []});
  });
});
