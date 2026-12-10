/**
 * Ad terms: a static paragraph in the standard small print style.
 */
import { registerBlockType } from '@wordpress/blocks';
import { useBlockProps, RichText } from '@wordpress/block-editor';
import { __ } from '@wordpress/i18n';
import metadata from './block.json';
import './style.scss';

registerBlockType( metadata.name, {
	edit( { attributes, setAttributes } ) {
		const blockProps = useBlockProps( { className: 'ace-ads-terms' } );
		return (
			<RichText
				{ ...blockProps }
				tagName="p"
				value={ attributes.content }
				onChange={ ( v ) => setAttributes( { content: v } ) }
				placeholder={ __( '18+ New customers only. Terms apply.', 'ace-ads-manager' ) }
			/>
		);
	},
	save( { attributes } ) {
		return <RichText.Content { ...useBlockProps.save( { className: 'ace-ads-terms' } ) } tagName="p" value={ attributes.content } />;
	},
} );
