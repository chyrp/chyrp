<form action="<?php echo url("submit"); ?>" enctype="multipart/form-data" accept-charset="utf-8" method="post" class="regular_post" onsubmit="if (! document.getElementById('confirm_submit_tos').checked) { alert('You must accept the Terms of Submission.'); return false; } else return true;">
        
    <span id="post_type_title" style="position: relative; font-size: 20px;">
    <?php echo __('Submit a Text Post', 'submission'); ?>
    </span>
    
    <div id="form_container">
        <h4 class="first"><?php echo __("Title", "submission"); ?> <span class="optional">(optional)</span></h4>
        <input class="text_field big wide" id="title" name="title" type="text" value="">

        <h4><?php echo __("Body", "submission"); ?></h4>
        <textarea class="big wide" id="body" name="body" rows="8"></textarea>
    </div>

    <label for="confirm_submit_tos">
        <div id="confirm_tos">
            <input type="checkbox" id="confirm_submit_tos" name="confirm_tos">
            <?php echo _f("I accept the <a href=\"%s\" target=\"_blank\">Terms of Submission</a>", array(url("terms_of_submission")), "submission"); ?>
        </div>
    </label>
    <br>

    <input type="text" placeholder="<?php echo fix(__('Name (required)', 'submission'), true); ?>" maxlength="25" name="name" id="name" required>
    <input type="email" placeholder="<?php echo fix(__('Email (required)', 'submission'), true); ?>" maxlength="100" name="email" id="email" required>
    <br>
    <p><button name="submit" type="submit" id="submit"><?php echo __('Submit', 'submission'); ?></button></p>
    <input type="hidden" name="hash" value="<?php echo fix(Config::current()->secure_hashkey, true); ?>" id="hash" />
</form>
