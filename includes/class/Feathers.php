<?php
    /**
     * Class: Feathers
     * Contains various functions, acts as the backbone for all feathers.
     */
    #[\AllowDynamicProperties]
    class Feathers {
        # Array: $instances
        # Holds all Feather instantiations.
        static $instances = array();

        # Array: $filters
        # Manages named Trigger filters for Feather fields.
        static $filters = array();

        # Array: $custom_filters
        # Manages custom Feather-provided Trigger filters.
        static $custom_filters = array();

        /**
         * Function: setFilter
         * Applies a filter to a specified field of the Feather.
         *
         * Parameters:
         *     $field - Attribute of the post to filter.
         *     $name - Name of the filter to use.
         *
         * See Also:
         *     <Trigger.filter>
         */
        protected function setFilter($field, $name) {
            self::$filters[get_class($this)][] = array("field" => $field, "name" => $name);
        }

        /**
         * Function: customFilter
         * Allows a Feather to apply its own filter to a specified field.
         *
         * Parameters:
         *     $field - Attribute of the post to filter.
         *     $name - Name of the class function to use as the filter.
         *     $priority - Priority of the filter. Filters with a lower number run first.
         *
         * See Also:
         *     <Trigger.filter>
         */
        protected function customFilter($field, $name, $priority = 10) {
            self::$custom_filters[get_class($this)][] = array('field' => $field, 'name' => $name, 'priority' => $priority);

            usort(self::$custom_filters[get_class($this)], function($a, $b) {
                return $a['priority'] <=> $b['priority'];
            });
        }

        /**
         * Function: respondTo
         * Allows a Feather to respond to a Trigger as a Module would.
         *
         * Parameters:
         *     $name - Name of the trigger to respond to.
         *     $function - Name of the class function to respond with.
         *     $priority - Priority of the response.
         *
         * See Also:
         *     <Trigger>
         */
        protected function respondTo($name, $function = null, $priority = 10) {
            fallback($function, $name);
            Trigger::current()->priorities[$name][] = array("priority" => $priority, "function" => array($this, $function));
        }

        /**
         * Function: setField
         * Sets the feather's fields for creating/editing posts with that feather.
         *
         * Parameters:
         *     $options - An array of key => val options for the field.
         *
         * Options:
         *     attr - The technical name for the field. Think $post->attr.
         *     type - The field type. (text, file, text_block, or select)
         *     label - The label for the field.
         *     preview - Is this field previewable?
         *     optional - Is this field optional?
         *     bookmarklet - What to fill this field by in the bookmarklet.
         *                   url or page_url - The URL of the page they're viewing when they open the bookmarklet.
         *                   title or page_title - The title of the page they're viewing when they open the bookmarklet.
         *                   selection - Their selection on the page they're viewing when they open the bookmarklet.
         *     extra - Stuff to output after the input field. Can be anything.
         *     note - A minor note to display next to the label text.
         */
        protected function setField($options) {
            fallback($options["classes"], array());

            if (isset($options["class"]))
                $options["classes"][] = $options["class"];

            if (isset($options["preview"]) and $options["preview"])
                $options["classes"][] = "preview_me";

            $this->fields[$options["attr"]] = $options;
        }

        /**
         * Function: bookmarkletSelected
         * The Feather that this function is called from will be selected when they open the Bookmarklet.
         */
        protected function bookmarkletSelected() {
            AdminController::current()->selected_bookmarklet = $this->safename;
        }

        /**
         * Function: bookmarkletFile
         * Checks whether the Bookmarklet was opened on a file with one of the given extensions.
         *
         * Parameters:
         *     $extensions - An array of lowercase file extensions, without the dot.
         */
        protected function bookmarkletFile($extensions) {
            if (empty($_GET['url']) or !is_string($_GET['url']))
                return false;

            $path = (string) parse_url($_GET['url'], PHP_URL_PATH);
            return in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), $extensions);
        }
    }
