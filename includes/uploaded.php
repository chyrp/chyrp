<?php
    # File: uploaded.php
    # Lists the uploaded images for the editor, for admin themes that still ask this file.
    # Deprecated: the editor asks admin/?action=uploaded_images instead. Removed in Chyrp 2.24.
    require "common.php";

    AdminController::current()->uploaded_images();
