<?php
    # File: uploader.php
    # Stores an image sent from the editor, for admin themes that still post to this file.
    # Deprecated: the editor posts to admin/?action=upload_image instead. Removed in Chyrp 2.24.
    require "common.php";

    AdminController::current()->upload_image();
