<?php
    class TestColumns extends Modules {
        public function manage_comments_column_header() {
            return '<th>Test Comments Column</th>';
        }

        public function manage_categories_column_header() {
            return '<th>Test Categories Column</th>';
        }

        public function manage_categories_column($category) {
            return '<td class="test_categories_column">'.fix($category['clean']).'</td>';
        }
    }
