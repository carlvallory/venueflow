<?php
defined('ABSPATH') || exit;
?>
<div class="wrap">
    <h1><?php echo $isNew ? esc_html__('Add Resource', 'venueflow') : esc_html__('Edit Resource', 'venueflow'); ?></h1>

    <form method="post" action="">
        <?php wp_nonce_field('venueflow_save_resource', 'venueflow_resource_nonce'); ?>

        <?php if (!$isNew): ?>
            <input type="hidden" name="resource_id" value="<?php echo esc_attr((string) $resource->resource_id); ?>">
        <?php endif; ?>

        <table class="form-table">
            <tr>
                <th><label for="resource_name"><?php esc_html_e('Name', 'venueflow'); ?></label></th>
                <td>
                    <input type="text" id="resource_name" name="resource_name" class="regular-text"
                           value="<?php echo esc_attr($resource->name ?? ''); ?>" required>
                </td>
            </tr>
            <tr>
                <th><label for="resource_description"><?php esc_html_e('Description', 'venueflow'); ?></label></th>
                <td>
                    <textarea id="resource_description" name="resource_description" class="large-text" rows="4"
                    ><?php echo esc_textarea($resource->description ?? ''); ?></textarea>
                </td>
            </tr>
            <tr>
                <th><label for="resource_status"><?php esc_html_e('Status', 'venueflow'); ?></label></th>
                <td>
                    <select id="resource_status" name="resource_status">
                        <option value="active" <?php selected($resource->status ?? 'active', 'active'); ?>>
                            <?php esc_html_e('Active', 'venueflow'); ?>
                        </option>
                        <option value="inactive" <?php selected($resource->status ?? '', 'inactive'); ?>>
                            <?php esc_html_e('Inactive', 'venueflow'); ?>
                        </option>
                    </select>
                </td>
            </tr>
        </table>

        <?php submit_button($isNew ? __('Create Resource', 'venueflow') : __('Update Resource', 'venueflow')); ?>
    </form>
</div>
