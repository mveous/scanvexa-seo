/** One-line explanations of content types and taxonomies, for the "Include ..." switches. */
import { __ } from '@wordpress/i18n';

const TYPES = {
	post: __( 'Your published blog posts.', 'scanvexa-seo' ),
	page: __( 'Standalone pages, such as About or Contact.', 'scanvexa-seo' ),
	product: __( 'The published products in your store.', 'scanvexa-seo' ),
};
const TAXONOMIES = {
	category: __( 'Pages that list the posts in a category.', 'scanvexa-seo' ),
	post_tag: __( 'Pages that list the posts with a tag.', 'scanvexa-seo' ),
	product_cat: __( 'Pages that list the products in a category.', 'scanvexa-seo' ),
	product_tag: __( 'Pages that list the products with a tag.', 'scanvexa-seo' ),
};

export const typeHelp = ( name ) =>
	TYPES[ name ] || __( 'Published items of this content type.', 'scanvexa-seo' );
export const taxonomyHelp = ( name ) =>
	TAXONOMIES[ name ] || __( 'Pages that list the items in each group.', 'scanvexa-seo' );
