(function($){
  function message($root,text,ok){$root.find('.ddcd-message').text(text).toggleClass('is-error',!ok).toggleClass('is-success',!!ok).show();}
  function showPanel($root,name){$root.find('.ddcd-panel').prop('hidden',true).filter('[data-panel="'+name+'"]').prop('hidden',false);$root.find('.ddcd-message').hide();}
  function send($form,action,extra){var data=$form.serializeArray();data.push({name:'action',value:'ddcd_'+action},{name:'nonce',value:DDCD.nonce});if(extra){Object.keys(extra).forEach(function(k){data.push({name:k,value:extra[k]});});}
    var $root=$form.closest('.ddcd');var $btn=$form.find('button[type="submit"],button:not([type])').first();$btn.prop('disabled',true).addClass('is-loading');
    $.post(DDCD.ajax,$.param(data)).done(function(r){message($root,r.data&&r.data.message?r.data.message:'درخواست انجام شد.',!!r.success);if(r.success){if(action==='send_otp'){$form.find('.ddcd-code-wrap').prop('hidden',false).hide().slideDown(150);$form.find('[data-verify]').prop('hidden',false);$btn.text('ارسال مجدد کد');}else if(['verify_register','login_password','login_otp','reset_password'].indexOf(action)>=0)window.location.reload();}}).fail(function(xhr){var r=xhr.responseJSON;message($root,r&&r.data&&r.data.message?r.data.message:'خطایی رخ داد. دوباره تلاش کنید.',false);if(action==='login_password')$root.find('.ddcd-forgot').prop('hidden',false);}).always(function(){$btn.prop('disabled',false).removeClass('is-loading');});
  }
  $(document).on('click','[data-show-panel]',function(e){e.preventDefault();var $root=$(this).closest('.ddcd');showPanel($root,$(this).data('show-panel'));});
  $(document).on('submit','.ddcd form[data-action]',function(e){e.preventDefault();var $f=$(this),action=$f.data('action');send($f,action,action==='send_otp'?{purpose:$f.data('purpose')}:null);});
  $(document).on('click','.ddcd-verify',function(){var $f=$(this).closest('form'),action=$(this).data('verify');send($f,action);});
})(jQuery);
