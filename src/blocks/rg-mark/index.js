/**
 * Responsible gambling mark: dynamic block, preview built from the settings
 * images passed in window.ace_ads_rg (see Ace_Ads_Blocks::editor_config).
 */
import { registerBlockType } from '@wordpress/blocks';
import { useBlockProps, InspectorControls, BlockControls, AlignmentToolbar } from '@wordpress/block-editor';
import { PanelBody, SelectControl, Placeholder, ExternalLink } from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import metadata from './block.json';
import './style.scss';

const CFG = window.ace_ads_rg || { row: null, uk: null, settings_url: '' };

function Edit( { attributes, setAttributes } ) {
	const { market, align } = attributes;
	const keys = market === 'auto' ? [ 'row', 'uk' ] : [ market ];
	const images = keys.filter( ( k ) => CFG[ k ] && CFG[ k ].url );
	const blockProps = useBlockProps( { className: images.length ? `ace-ads-rg ace-ads-rg--${ align }` : undefined } );

	const controls = (
		<>
			<BlockControls group="block">
				<AlignmentToolbar value={ align } onChange={ ( v ) => setAttributes( { align: v || 'left' } ) } />
			</BlockControls>
			<InspectorControls>
				<PanelBody title={ __( 'Market', 'ace-ads-manager' ) }>
					<SelectControl
						label={ __( 'Show', 'ace-ads-manager' ) }
						value={ market }
						options={ [
							{ value: 'auto', label: __( 'Automatic (UK mark in the UK, default elsewhere)', 'ace-ads-manager' ) },
							{ value: 'uk', label: __( 'UK mark only', 'ace-ads-manager' ) },
							{ value: 'row', label: __( 'Default mark only', 'ace-ads-manager' ) },
						] }
						onChange={ ( v ) => setAttributes( { market: v } ) }
						__nextHasNoMarginBottom
					/>
				</PanelBody>
			</InspectorControls>
		</>
	);

	if ( ! images.length ) {
		return (
			<div { ...blockProps }>
				{ controls }
				<Placeholder icon="shield" label={ __( 'Responsible gambling mark', 'ace-ads-manager' ) }>
					<p>
						{ __( 'No mark image is set. Add them under Settings > Ads Manager > Slots > Responsible gambling marks.', 'ace-ads-manager' ) }{ ' ' }
						{ CFG.settings_url && <ExternalLink href={ CFG.settings_url }>{ __( 'Open settings', 'ace-ads-manager' ) }</ExternalLink> }
					</p>
				</Placeholder>
			</div>
		);
	}

	return (
		<div { ...blockProps }>
			{ controls }
			{ images.map( ( k ) => (
				<img key={ k } src={ CFG[ k ].url } alt={ CFG[ k ].alt || '' } width={ CFG[ k ].width || undefined } height={ CFG[ k ].height || undefined } />
			) ) }
		</div>
	);
}

registerBlockType( metadata.name, { edit: Edit, save: () => null } );
