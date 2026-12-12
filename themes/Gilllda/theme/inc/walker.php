<?php
class Footer_Walker_Nav_Menu extends Walker_Nav_Menu
{
    function start_el(&$output, $item, $depth = 0, $args = null, $id = 0) {
        $classes = empty($item->classes) ? array() : (array)$item->classes;

        // Check if the menu item is the current page
        if (
            in_array('current_page_item', $classes) ||
            in_array('current_page_parent', $classes) ||
            in_array('current-page-ancestor', $classes)) {
            $classes[] = '!text-black before:scale-x-100'; // Add your custom active class
        }

        // Unique group class per menu item and depth, for scoped hover
        $group_class = 'group-depth' . $depth . '-item' . $item->ID;

        // Add different classes to <li> based on depth
        if ($depth === 0) {
            $classes[] = 'footer-menu-item depth-0 group/depth-0 before:absolute before:origin-right before:bg-secondary/50 before:h-0.5 before:w-full before:-bottom-1 before:duration-400 before:ease-in-out before:scale-x-0 hover:before:scale-100 before:transition-all';
        } elseif ($depth === 1) {
            $classes[] = 'footer-menu-item depth-1 border border-gray-100 group/depth-1 px-2 hover:bg-gray-50 hover:pl-1 transition-all';
        } elseif ($depth === 2) {
            $classes[] = 'footer-menu-item depth-2  group/depth-2';
        } else {
            $classes[] = 'footer-menu-item depth-' . $depth . ' ' . $group_class;
        }

        $class_names = join(' ', apply_filters('nav_menu_css_class', array_filter($classes), $item, $args));
        $class_names = ' class="' . esc_attr($class_names) . ' gap-1 flex items-center text-black/80 relative transition-all text-sm hover:text-black"';

        $output .= '<li' . $class_names . '>';

        // Prepare <a> classes based on depth
        $a_classes = 'transition ';
        if ($depth === 0) {
            $a_classes .= 'footer-link depth-0 text-base';
        } elseif ($depth === 1) {
            $a_classes .= 'footer-link depth-1 text-sm font-medium w-full p-2';
        } elseif ($depth === 2) {
            $a_classes .= 'footer-link depth-2 text-sm pl-6';
        } else {
            $a_classes .= 'footer-link depth-' . $depth;
        }

        $atts = array();
        $atts['href'] = !empty($item->url) ? $item->url : '';
        $atts['class'] = $a_classes;

        $attributes = '';
        foreach ($atts as $attr => $value) {
            if (!empty($value)) {
                $attributes .= ' ' . $attr . '="' . esc_attr($value) . '"';
            }
        }

        $title = apply_filters('the_title', $item->title, $item->ID);
        $output .= '<a' . $attributes . '>' . $title . '</a>';
    }

    function start_lvl(&$output, $depth = 0, $args = null)
    {
        global $wp_query;

        $svg_icon_down = '<svg width="12" height="12" fill="currentColor" class="-rotate-90 transition-all inline-block group-hover/depth-0:rotate-90" viewBox="0 0 16 16">
                        <path fill-rule="evenodd" d="M11.354 1.646a.5.5 0 0 1 0 .708L5.707 8l5.647 5.646a.5.5 0 0 1-.708.708l-6-6a.5.5 0 0 1 0-.708l6-6a.5.5 0 0 1 .708 0"/>
                    </svg>';
        $svg_icon = '<svg width="12" height="12" fill="currentColor" class="transition-all inline-block" viewBox="0 0 16 16">
                        <path fill-rule="evenodd" d="M11.354 1.646a.5.5 0 0 1 0 .708L5.707 8l5.647 5.646a.5.5 0 0 1-.708.708l-6-6a.5.5 0 0 1 0-.708l6-6a.5.5 0 0 1 .708 0"/>
                    </svg>';

        if ($depth === 0) {
            $output .= $svg_icon_down;
            $output .= '<ul class="hidden group-hover/depth-0:flex absolute z-50 top-full right-0 pt-4 min-w-[200px] bg-gradient-to-t from-white from-90% border border-t-transparent border-gray-200 rounded-t-none rounded-md p-2 gap-1 flex-col">';
        } elseif ($depth === 1) {
            // Depth 2 submenu (opens to the right)
            $output .= $svg_icon;
            $output .= '<ul class="hidden group-hover/depth-1:flex absolute z-50 top-0 right-full ms-0.5 min-w-[200px] bg-white border border-gray-200 border-s-transparent rounded-l-md p-2 overflow-hidden gap-1 flex-col">';
        } else {
            // Depth 3+ fallback (opens to right)
            $output .= $svg_icon;
            $output .= '<ul class="hidden absolute z-50 top-0 left-full pl-4 min-w-[200px] bg-white border border-gray-200 rounded-md p-4 overflow-hidden shadow-lg gap-3 flex-col">';
        }
    }

    function end_lvl(&$output, $depth = 0, $args = null)
    {
        $output .= '</ul>';
    }
}
class Mobile_Walker_Nav_Menu extends Walker_Nav_Menu
{
    // Store current parent item ID so start_lvl() can bind the submenu to its toggle.
    private $current_parent_id = 0;

    /**
     * Mobile drawer item: the whole row is one tap target (min 48px); a parent row toggles its
     * submenu instead of navigating. Active page = navy row.
     */
    function start_el(&$output, $item, $depth = 0, $args = null, $id = 0)
    {
        $classes = empty($item->classes) ? array() : (array) $item->classes;
        $active  = (bool) array_intersect(['current-menu-item', 'current_page_item', 'current_page_parent', 'current-page-ancestor', 'current-menu-ancestor'], $classes);

        $has_children = !empty($args->walker->has_children);
        $alpine_key   = 'open' . (int) $item->ID;

        $li_classes = join(' ', apply_filters('nav_menu_css_class', array_filter($classes), $item, $args));
        $li_classes .= $depth === 0
            ? ' overflow-hidden rounded-2xl border ' . ($active ? 'border-primary bg-primary text-white' : 'border-gray-100 bg-white text-gray-700')
            : '';

        if ($has_children) {
            $this->current_parent_id = $item->ID;
            $output .= '<li class="' . esc_attr($li_classes) . '" x-data="{ ' . $alpine_key . ': ' . ($active ? 'true' : 'false') . ' }">';
        } else {
            $output .= '<li class="' . esc_attr($li_classes) . '">';
        }

        $title = apply_filters('the_title', $item->title, $item->ID);
        $row   = 'flex w-full items-center justify-between gap-3 text-start transition-colors ' . ($depth === 0 ? 'min-h-12 px-4 text-sm font-bold' : 'min-h-11 rounded-xl px-3 text-sm font-medium ' . ($active ? 'bg-white text-primary' : 'text-gray-600 hover:bg-white'));
        $chev  = '<svg class="size-4 shrink-0 ' . ($active && $depth === 0 ? 'text-white/70' : 'text-gray-300') . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 18l-6-6 6-6"/></svg>';

        if ($has_children) {
            $chev_down = '<svg class="size-4 shrink-0 transition-transform duration-300 ' . ($active ? 'text-white/70' : 'text-gray-400') . '" :class="' . $alpine_key . ' && \'-rotate-180\'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg>';
            $output   .= '<button type="button" class="' . esc_attr($row) . ' cursor-pointer" @click="' . $alpine_key . ' = !' . $alpine_key . '" :aria-expanded="' . $alpine_key . '.toString()"><span class="min-w-0 truncate">' . $title . '</span>' . $chev_down . '</button>';
        } else {
            $output .= '<a href="' . esc_url(!empty($item->url) ? $item->url : '#') . '" class="' . esc_attr($row) . '"' . ($active ? ' aria-current="page"' : '') . '><span class="min-w-0 truncate">' . $title . '</span>' . $chev . '</a>';
        }
    }

    function start_lvl(&$output, $depth = 0, $args = null)
    {
        $alpine_key = 'open' . (int) $this->current_parent_id;
        $output    .= '<ul class="m-0 grid list-none gap-1 bg-gray-50 p-2 text-gray-700" x-show="' . $alpine_key . '" x-cloak>';
    }

    function end_lvl(&$output, $depth = 0, $args = null)
    {
        $output .= '</ul>';
    }
}
