/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

/* global $ */
$(() => {
  const $thread = $('#customer-thread-view');

  if (!$thread.length) {
    return;
  }

  const $modal = $('#myModal');
  const $comment = $modal.find('#message_forward');
  const $email = $modal.find('#message_forward_email');
  const $submit = $modal.find('button[name="submitForward"]');

  $modal.find('select[name="id_employee_forward"]').on('change', function () {
    const recipient = $(this).val();
    $submit.prop('disabled', recipient === '-1');

    if (Number(recipient) >= 0) {
      $comment.show(400);
    } else {
      $comment.hide(200);
    }

    if (recipient === '0') {
      $email.show(200);
    } else {
      $email.hide(200);
    }
  });

  $modal.find('textarea[name="message_forward"]').on('click', function () {
    if (this.value === this.defaultValue) {
      this.value = '';
    }
  });

  window.setTimeout(() => {
    $.ajax({
      type: 'POST',
      url: 'index.php',
      async: true,
      dataType: 'json',
      data: {
        ajax: 1,
        controller: 'AdminCustomerThreads',
        action: 'markAsRead',
        token: $thread.attr('data-mark-as-read-token'),
        id_thread: Number($thread.attr('data-customer-thread-id')),
      },
    });
  }, 3000);
});
