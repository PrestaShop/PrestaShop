/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */
const {expect} = require('chai');
const {JSDOM} = require('jsdom');

const dom = new JSDOM('<!doctype html><html><body></body></html>');
// jquery binds to the ambient document when there is one, so publish the jsdom globals first
global.window = dom.window;
global.document = dom.window.document;
// Not a global in node before 21
if (!global.navigator) {
  global.navigator = dom.window.navigator;
}
const $ = require('jquery');
dom.window.$ = $;
dom.window.jQuery = $;
global.$ = $;
global.jQuery = $;

// The bundle ends with the jQuery plugin, whose empty result replaces Bloodhound as the module's export in node
require('typeahead.js');
require.cache[require.resolve('typeahead.js')].exports = require('typeahead.js/dist/bloodhound');

const {default: AutoEntitySearchInput} = require('../../js/components/form/auto-entity-search-input');
const {default: EntitySearchInput, ENTITY_SEARCH_INPUT_DATA_KEY} = require('../../js/components/entity-search-input');

// What EntitySearchInputType renders, reduced to the container and its search input
const widget = (id, extraClass = '') => `
  <div id="${id}" class="entity-search-widget ${extraClass}" data-remote-url="/search?q=__QUERY__">
    <input id="${id}_search" class="entity-search-input" type="text">
  </div>
`;
const autoWidget = (id) => widget(id, 'js-entity-search-input');
const instanceOf = (id) => $(`#${id}`).data(ENTITY_SEARCH_INPUT_DATA_KEY);
const typeaheadsIn = (id) => $(`#${id} .twitter-typeahead`).length;

describe('AutoEntitySearchInput', () => {
  it('initialises every container that asked for it', () => {
    document.body.innerHTML = autoWidget('a') + autoWidget('b');

    const instances = new AutoEntitySearchInput().getEntitySearchInputs();

    expect(instances.length).to.equal(2);
    expect(instances[0] instanceof EntitySearchInput).to.equal(true);
    expect(instances[0] === instanceOf('a')).to.equal(true);
    expect(instances[1] === instanceOf('b')).to.equal(true);
  });

  it('ignores the containers that did not ask for it', () => {
    document.body.innerHTML = widget('a');

    expect(new AutoEntitySearchInput().getEntitySearchInputs().length).to.equal(0);
    expect(typeaheadsIn('a')).to.equal(0);
  });

  it('leaves a container already initialised by the page alone', () => {
    document.body.innerHTML = autoWidget('owned') + autoWidget('free');
    const owner = new EntitySearchInput($('#owned'), {});

    const instances = new AutoEntitySearchInput().getEntitySearchInputs();

    expect(typeaheadsIn('owned')).to.equal(1);
    expect(typeaheadsIn('free')).to.equal(1);
    expect(instanceOf('owned') === owner).to.equal(true);
    expect(instances.length).to.equal(1);
    expect(instances[0] === instanceOf('free')).to.equal(true);
  });
});
