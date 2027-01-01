/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

$(function () {
  const $dialog = $('#group_discount_category_fancybox');

  $('#group_discount_category').fancybox({
    beforeLoad: function () {
      $dialog.show();
      $dialog.find('.tree-panel-heading-controls').css('margin', '-40px 0px 20px');
      $dialog.find('.form-horizontal').css('padding', '10px');
      initFancyBox();
    },
    beforeClose: function () {
      $dialog.hide();
    }
  });

  $dialog.on('click', '.js-add-category-reduction', addCategoryReduction);
  $('#group_discount_category_table').on('click', '.js-delete-category-reduction', function (event) {
    event.preventDefault();
    deleteCategoryReduction($(this).closest('tr').attr('id'));
  });

  $('#authorized-modules').on('change', 'input[type="radio"]', function () {
    const field = this.value === '1' ? 'modulesBoxAuth[]' : 'modulesBoxUnauth[]';
    $(this).closest('.input-group').find('input[type="hidden"]').attr('name', field);
  });
});

function initFancyBox() {
  $('#group_discount_category_fancybox [name="id_category"]:checked').prop('checked', false);
  $('#category_reduction_fancybox').val('0.00');
}

function deleteCategoryReduction(idCategory) {
  $(`#group_discount_category_table tr#${idCategory}`).fadeOut('slow', function () {
    $(this).remove();
  });
}

function addCategoryReduction() {
  const $table = $('#group_discount_category_table');
  const idCategory = $('#group_discount_category_fancybox [name="id_category"]:checked').val();

  if ($table.find(`.category_reduction[name="category_reduction[${idCategory}]"]`).length) {
    jAlert($table.attr('data-duplicate-message'));
    return false;
  }

  $.ajax({
    type: 'POST',
    url: 'index.php',
    dataType: 'json',
    data: {
      ajax: '1',
      token: $table.attr('data-token'),
      controller: 'AdminGroups',
      action: 'addCategoryReduction',
      category_reduction: $('#category_reduction_fancybox').val(),
      id_category: idCategory
    },
    success: function (response) {
      if (response.hasError) {
        const errors = $.map(response.errors, function (message) {
          return $('<div>').html(message).text();
        });
        jAlert(errors.join('\n'));
        return;
      }

      const $row = $('<tr>', {class: 'alt_row', id: response.id_category});
      // Tools::getPath returns the category breadcrumb with its edit links.
      $('<td>').html(response.catPath).appendTo($row);
      const discount = $table.attr('data-discount-label');
      const percent = $table.attr('data-percent-label');
      $('<td>').text(`${discount} ${response.discount}${percent}`).appendTo($row);

      const $actions = $('<td>').appendTo($row);
      $('<a>', {href: '#', class: 'btn btn-default js-delete-category-reduction'})
        .append($('<i>', {class: 'icon-trash'}), document.createTextNode(' ' + $table.attr('data-delete-label')))
        .appendTo($actions);
      $('<input>', {
        type: 'hidden',
        class: 'category_reduction',
        name: `category_reduction[${response.id_category}]`,
        value: response.discount
      }).appendTo($actions);

      $table.append($row);
      $.fancybox.close();
    }
  });

  return false;
}
