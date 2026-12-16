<?php
    function rename_submission_permission() {
        $misspelled = array('id' => 'submit_article', 'name' => 'Submit Aritcles');
        if (SQL::current()->count('permissions', $misspelled))
            echo __('Correcting the name of the "Submit Articles" permission...', 'submission').
                 test(SQL::current()->update('permissions', $misspelled, array('name' => 'Submit Articles')));
    }

    rename_submission_permission();
