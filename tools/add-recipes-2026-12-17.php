<?php
/**
 * Add three new recipes as DRAFTS, in the same shape as the existing vance_recipe posts.
 * The set has a festive mood (sage, pomegranate, chestnut, rosemary, orange, sprouts)
 * and never names the holiday.
 *
 *   wp eval-file add-recipes-2026-12-17.php            # dry run, writes nothing
 *   wp eval-file add-recipes-2026-12-17.php apply      # creates or updates the drafts
 *
 * Shape copied from live recipes 4327 and 4130: post_content is <h2>intro</h2> then
 * <p>why it works</p>; post_excerpt equals the intro; ingredients are
 * [ { section, items[] } ]; method is a flat list of steps; kcal and grams are integers.
 *
 * Rules kept from CLAUDE.md "Recipe labels":
 * - Only labels from the 14-term registry are used.
 * - Low Fibre, High Fibre and Low FODMAP are NOT set. Low FODMAP needs dietitian sign-off.
 *   The fibre labels are formulas in Daisy's sheet, so she must run them on the new figures.
 * - Drafts have no featured image yet. Add the photo before publishing.
 * Idempotent: a post found by slug (or by its earlier slug, 'old_slug') is updated while it is
 * still a draft. A published post is never touched.
 */

$vance_apply = in_array( 'apply', isset( $args ) ? (array) $args : array(), true );
// 'update-live' also lets the script rewrite a recipe that is already published. The status is kept.
$vance_live = in_array( 'update-live', isset( $args ) ? (array) $args : array(), true );

$vance_recipes = array(
	array(
		'slug'     => 'sage-spinach-and-feta-egg-muffins-with-pomegranate',
		'old_slug' => 'spinach-and-feta-egg-muffins',
		'title'    => 'Sage, Spinach and Feta Egg Muffins with Pomegranate',
		'intro'    => 'Soft, savoury egg muffins with sage, spinach and feta, topped with ruby pomegranate seeds.',
		'why'      => 'Eggs and feta supply protein; spinach and courgette add vegetables cooked until soft, and sage gives a warm, savoury flavour. Pomegranate seeds add a fresh, juicy contrast and a splash of colour for a table that looks special. Make a batch, cool the muffins quickly, then keep them in the fridge and eat them within 48 hours, or freeze them. Reheat until steaming hot, and add the pomegranate fresh when you serve. Contains egg and milk. Use feta labelled as suitable for vegetarians if you avoid animal rennet, and check the label if you avoid unpasteurised cheese.',
		'cat'      => 'breakfast',
		'tags'     => array( 'gluten-free', 'vegetarian', 'no-onion', 'no-garlic', 'refined-sugar-free', 'ibd' ),
		'servings' => 4,
		'prep'     => 10,
		'cook'     => 20,
		'kcal'     => 225,
		'protein'  => 15,
		'carbs'    => 3,
		'fat'      => 16,
		'fibre'    => 1,
		'items'    => array(
			'6 large eggs',
			'100 g baby spinach, finely chopped',
			'60 g courgette, grated (weigh before squeezing), then squeezed dry',
			'80 g feta, crumbled (labelled suitable for vegetarians)',
			'1 tablespoon olive oil',
			'1 tablespoon fresh sage, finely chopped, or 1 teaspoon dried sage',
			'Black pepper, to taste',
			'3 tablespoons pomegranate seeds, to serve',
		),
		'method'   => array(
			'Heat the oven to 180°C (160°C fan). Grease 8 holes of a standard 12-hole muffin tin with a little of the olive oil.',
			'Warm the remaining oil in a frying pan. Cook the spinach and courgette for 2 to 3 minutes until soft, then leave to cool for 5 minutes.',
			'Whisk the eggs with the sage and black pepper. Stir in the cooled vegetables and the feta.',
			'Divide the mixture between the 8 holes of the tin.',
			'Bake for 18 to 20 minutes until the muffins are fully set in the centre, with no wet egg, and lightly golden.',
			'Leave to cool in the tin for 5 minutes before lifting out. Serve 2 muffins per person, warm or cold, with the pomegranate seeds scattered on top.',
		),
	),
	array(
		'slug'     => 'roast-parsnip-chestnut-and-red-lentil-soup',
		'old_slug' => 'red-lentil-carrot-and-ginger-soup',
		'title'    => 'Roast Parsnip, Chestnut and Red Lentil Soup',
		'intro'    => 'A velvety, lightly spiced soup of sweet parsnip, chestnut and red lentils, finished with thyme.',
		'why'      => 'Red lentils provide plant protein and starchy carbohydrate; parsnip and chestnut give a naturally sweet, nutty flavour, and a pinch of nutmeg adds a warming note. Blending gives a smooth texture. Shop-bought stock can contain onion, garlic, celery, milk, gluten or added sugar, so check the label and choose a stock that suits you. This recipe is only gluten-free, dairy-free, vegan and free from onion and garlic when the stock, lentils and chestnuts are too. Contains chestnuts, so check this suits you if you avoid nuts.',
		'cat'      => 'lunch',
		'tags'     => array( 'vegan-friendly', 'vegetarian', 'dairy-free', 'gluten-free', 'no-onion', 'no-garlic', 'refined-sugar-free', 'ibd' ),
		'servings' => 2,
		'prep'     => 15,
		'cook'     => 40,
		'kcal'     => 420,
		'protein'  => 16,
		'carbs'    => 63,
		'fat'      => 7,
		'fibre'    => 14,
		'items'    => array(
			'250 g parsnips, peeled and cut into 2 cm pieces',
			'100 g dried split red lentils, rinsed',
			'100 g plain, cooked, peeled chestnuts (unsweetened; drain if packed in liquid)',
			'2 teaspoons olive oil',
			'1 teaspoon fresh thyme leaves',
			'¼ teaspoon ground nutmeg',
			'800 ml mild vegetable stock, made up (choose one that is free from onion, garlic, gluten and milk if you need that)',
			'1 teaspoon lemon juice',
		),
		'method'   => array(
			'Heat the oven to 200°C (180°C fan). Toss the parsnips with half of the olive oil on a baking tray and roast for 20 minutes until soft and lightly golden.',
			'Warm the remaining oil in a large saucepan over a medium heat. Add the thyme and nutmeg and stir for 30 seconds.',
			'Add the roasted parsnips, lentils, chestnuts and stock. Bring to the boil, then lower the heat and simmer for about 20 minutes, or follow the cooking instructions on the lentil packet, until the lentils are completely soft.',
			'Take the pan off the heat. Blend with a stick blender, keeping the blender head under the surface to avoid splashes, until smooth. Leave some texture if you prefer.',
			'Stir in the lemon juice. Add a splash of water if the soup is too thick, and serve hot.',
		),
	),
	array(
		'slug'     => 'baked-salmon-with-orange-rosemary-potatoes-and-sprouts',
		'old_slug' => 'baked-salmon-with-lemon-and-dill-potatoes',
		'title'    => 'Baked Salmon with Orange, Rosemary Potatoes and Sprouts',
		'intro'    => 'Tender baked salmon with orange and thyme, served with golden rosemary potatoes and roasted Brussels sprouts.',
		'why'      => 'Salmon provides protein and long-chain omega-3 fatty acids; potatoes supply starchy carbohydrate and sprouts add vegetables. Orange and rosemary give a bright, aromatic finish that suits a celebration meal. Cook the salmon until it flakes easily and is cooked all the way through. Contains fish.',
		'cat'      => 'dinner',
		'tags'     => array( 'gluten-free', 'dairy-free', 'no-onion', 'no-garlic', 'refined-sugar-free', 'omega-3-rich', 'high-protein', 'ibd' ),
		'servings' => 2,
		'prep'     => 10,
		'cook'     => 35,
		'kcal'     => 600,
		'protein'  => 35,
		'carbs'    => 36,
		'fat'      => 33,
		'fibre'    => 8,
		'items'    => array(
			'2 salmon fillets (about 140 g each), skinless and boneless',
			'350 g baby potatoes, halved',
			'150 g Brussels sprouts, trimmed and halved',
			'2 tablespoons olive oil',
			'1 orange, half sliced and half juiced',
			'1 tablespoon fresh rosemary, finely chopped',
			'1 teaspoon fresh thyme leaves',
			'Black pepper, to taste',
		),
		'method'   => array(
			'Heat the oven to 200°C (180°C fan).',
			'Toss the potatoes with half of the olive oil and the rosemary on a large baking tray. Roast for 20 minutes.',
			'Move the potatoes to one side. Add the salmon and sprouts to the tray. Drizzle with the rest of the oil and the orange juice, then lay the orange slices on the salmon to flavour it, and scatter with the thyme.',
			'Roast for 12 to 15 minutes. Check the thickest part of the salmon: the flesh should be opaque and flake easily. If the potatoes or sprouts need longer, take the salmon out and keep it warm while they finish.',
			'Check the salmon is cooked all the way through and feel for any pin bones. Season with black pepper and serve. Move the orange slices to the side of the plate and do not eat the peel.',
		),
	),
);

$vance_problems = array();
foreach ( $vance_recipes as $r ) {
	$cat = get_term_by( 'slug', $r['cat'], 'vance_recipe_cat' );
	if ( ! $cat ) {
		$vance_problems[] = $r['slug'] . ': category ' . $r['cat'] . ' not found';
	}
	foreach ( $r['tags'] as $t ) {
		if ( ! get_term_by( 'slug', $t, 'vance_recipe_tag' ) ) {
			$vance_problems[] = $r['slug'] . ': tag ' . $t . ' not found';
		}
	}
	// Energy check: 4/4/9 kcal per gram must land within 8 percent of the stated kcal.
	$calc = 4 * $r['protein'] + 4 * $r['carbs'] + 9 * $r['fat'] + 2 * $r['fibre']; // Carbs are available carbohydrate; fibre adds about 2 kcal per gram.
	if ( abs( $calc - $r['kcal'] ) > 0.08 * $r['kcal'] ) {
		$vance_problems[] = $r['slug'] . ": kcal $r[kcal] does not match macros ($calc)";
	}
	// The holiday is never named.
	if ( preg_match( '/christmas|xmas/i', wp_json_encode( $r ) ) ) {
		$vance_problems[] = $r['slug'] . ': names the holiday';
	}
}
if ( $vance_problems ) {
	WP_CLI::error( implode( "\n", $vance_problems ) );
}

foreach ( $vance_recipes as $r ) {
	// Direct query: get_posts( 'name' ) returned nothing for existing drafts on this site.
	global $wpdb;
	$found = $wpdb->get_row(
		$wpdb->prepare(
			"SELECT ID, post_status FROM {$wpdb->posts} WHERE post_type = 'vance_recipe' AND post_name IN ( %s, %s ) AND post_status <> 'trash' ORDER BY ID DESC LIMIT 1",
			$r['slug'],
			$r['old_slug']
		)
	);
	$id = 0;
	if ( $found ) {
		if ( 'draft' !== $found->post_status && ! $vance_live ) {
			WP_CLI::log( $r['slug'] . ': exists and is ' . $found->post_status . ', left alone (add update-live to rewrite it)' );
			continue;
		}
		$id = (int) $found->ID;
	}
	$status = $found ? $found->post_status : 'draft';
	if ( ! $vance_apply ) {
		WP_CLI::log( $r['slug'] . ': would ' . ( $id ? "update draft $id" : 'create as draft' ) );
		continue;
	}
	$post = array(
		'post_type'    => 'vance_recipe',
		'post_status'  => $status,
		'post_title'   => $r['title'],
		'post_name'    => $r['slug'],
		'post_excerpt' => $r['intro'],
		'post_content' => '<h2>' . $r['intro'] . "</h2>\n\n<p>" . $r['why'] . "</p>\n",
		'post_author'  => 0,
	);
	if ( $id ) {
		$post['ID'] = $id;
	}
	$id = wp_insert_post( wp_slash( $post ), true );
	if ( is_wp_error( $id ) ) {
		WP_CLI::error( $r['slug'] . ': ' . $id->get_error_message() );
	}
	wp_set_object_terms( $id, array( $r['cat'] ), 'vance_recipe_cat', false );
	wp_set_object_terms( $id, $r['tags'], 'vance_recipe_tag', false );
	update_post_meta( $id, '_vance_recipe_servings', $r['servings'] );
	update_post_meta( $id, '_vance_recipe_prep_min', $r['prep'] );
	update_post_meta( $id, '_vance_recipe_cook_min', $r['cook'] );
	update_post_meta( $id, '_vance_recipe_kcal', $r['kcal'] );
	update_post_meta( $id, '_vance_recipe_protein_g', $r['protein'] );
	update_post_meta( $id, '_vance_recipe_carbs_g', $r['carbs'] );
	update_post_meta( $id, '_vance_recipe_fat_g', $r['fat'] );
	update_post_meta( $id, '_vance_recipe_fibre_g', $r['fibre'] );
	update_post_meta( $id, '_vance_recipe_ingredients', array( array( 'section' => '', 'items' => $r['items'] ) ) );
	update_post_meta( $id, '_vance_recipe_method', $r['method'] );
	$back = get_post_meta( $id, '_vance_recipe_method', true );
	WP_CLI::log( $r['slug'] . ': draft ' . $id . ' written, ' . count( $back ) . ' steps, ' . count( wp_get_object_terms( $id, 'vance_recipe_tag' ) ) . ' tags' );
}
WP_CLI::success( $vance_apply ? 'Applied.' : 'Dry run only. Add the word apply to write.' );
