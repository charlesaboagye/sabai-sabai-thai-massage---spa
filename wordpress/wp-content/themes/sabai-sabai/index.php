<?php get_header(); ?>
<section class="site-content">
	<?php if (have_posts()) : while (have_posts()) : the_post(); ?>
		<article <?php post_class('site-article'); ?>><h1><a href="<?php the_permalink(); ?>"><?php the_title(); ?></a></h1><div><?php the_content(); ?></div></article>
	<?php endwhile; else : ?><p><?php esc_html_e('Nothing found.', 'sabai-sabai'); ?></p><?php endif; ?>
</section>
<?php get_footer(); ?>
