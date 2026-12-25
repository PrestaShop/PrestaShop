/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

import ComponentsMap from '@components/components-map';
import EntitySearchInput, {ENTITY_SEARCH_INPUT_DATA_KEY} from '@js/components/entity-search-input';

const {$} = window;

/**
 * Initialises every entity search input that asked for it in its form type, so a page does not have
 * to instantiate them one by one.
 *
 * EntitySearchInput itself stays a one container component: it builds a remote source and an
 * autocomplete widget per container, so the loop belongs here rather than in the component. Every
 * setting is already carried by the data attributes the widget template renders, and
 * EntitySearchInput reads options in the order input, data attribute, default, so an empty object
 * is all this has to pass.
 *
 * A container that already carries an instance is left to the page that built it: a second one
 * would bind two autocompletes to the same input.
 */
export default class AutoEntitySearchInput {
  private readonly entitySearchInputs: EntitySearchInput[];

  constructor(selector: string = ComponentsMap.entitySearchInput.autoInitSelector) {
    this.entitySearchInputs = $(selector)
      .toArray()
      .filter((container: HTMLElement) => !$(container).data(ENTITY_SEARCH_INPUT_DATA_KEY))
      .map((container: HTMLElement) => new EntitySearchInput($(container), {}));
  }

  /**
   * The components created here, in document order, for a page that needs to reach one of them after
   * automatic initialisation. Containers the page initialised itself are not included.
   */
  getEntitySearchInputs(): EntitySearchInput[] {
    return this.entitySearchInputs;
  }
}
