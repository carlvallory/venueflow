<?php
defined('ABSPATH') || exit;
?>
<div class="wrap">
    <h1 class="wp-heading-inline"><?php esc_html_e('VenueFlow Resources', 'venueflow'); ?></h1>
    <a href="<?php echo esc_url(admin_url('admin.php?page=venueflow-resource-edit')); ?>" class="page-title-action">
        <?php esc_html_e('Add New', 'venueflow'); ?>
    </a>
    <hr class="wp-header-end">

    <?php if (isset($_GET['deleted'])): ?>
        <div class="notice notice-success is-dismissible"><p><?php esc_html_e('Resource deleted.', 'venueflow'); ?></p></div>
    <?php endif; ?>

    <?php if (isset($_GET['saved'])): ?>
        <div class="notice notice-success is-dismissible"><p><?php esc_html_e('Resource saved.', 'venueflow'); ?></p></div>
    <?php endif; ?>

    <table class="wp-list-table widefat fixed striped">
        <thead>
            <tr>
                <th><?php esc_html_e('Name', 'venueflow'); ?></th>
                <th><?php esc_html_e('Slug', 'venueflow'); ?></th>
                <th><?php esc_html_e('Status', 'venueflow'); ?></th>
                <th><?php esc_html_e('Actions', 'venueflow'); ?></th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($resources)): ?>
                <tr><td colspan="4"><?php esc_html_e('No resources found.', 'venueflow'); ?></td></tr>
            <?php else: ?>
                <?php foreach ($resources as $resource): ?>
                    <tr>
                        <td>
                            <strong>
                                <a href="<?php echo esc_url(admin_url('admin.php?page=venueflow-resource-edit&resource_id=' . $resource->resource_id)); ?>">
                                    <?php echo esc_html($resource->name); ?>
                                </a>
                            </strong>
                        </td>
                        <td><?php echo esc_html($resource->slug); ?></td>
                        <td><?php echo esc_html(ucfirst($resource->status)); ?></td>
                        <td>
                            <a href="<?php echo esc_url(admin_url('admin.php?page=venueflow-resource-edit&resource_id=' . $resource->resource_id)); ?>">
                                <?php esc_html_e('Edit', 'venueflow'); ?>
                            </a>
                            |
                            <a href="<?php echo esc_url(wp_nonce_url(
                                admin_url('admin.php?page=venueflow-resources&action=delete&resource_id=' . $resource->resource_id),
                                'venueflow_delete_resource'
                            )); ?>" class="delete" onclick="return confirm('<?php esc_attr_e('Are you sure?', 'venueflow'); ?>');">
                                <?php esc_html_e('Delete', 'venueflow'); ?>
                            </a>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>
</div>
