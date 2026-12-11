/**
 * Ad edit screen (block editor): Offer and Placement rules panels in the
 * document sidebar, saving straight to post meta over REST.
 */
import { registerPlugin } from '@wordpress/plugins';
import { PluginDocumentSettingPanel } from '@wordpress/editor';
import { useEntityProp } from '@wordpress/core-data';
import { useSelect } from '@wordpress/data';
import { useState, useMemo, useEffect } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import {
	TextControl,
	SelectControl,
	TextareaControl,
	CheckboxControl,
	Button,
	ComboboxControl,
	Notice,
	__experimentalNumberControl as NumberControl,
	__experimentalVStack as VStack,
	__experimentalHStack as HStack,
	__experimentalText as Text,
	Card,
	CardBody,
	CardHeader,
	CardFooter,
	ExternalLink,
} from '@wordpress/components';

const CFG = window.ace_ads_editor || { slots: {}, target_types: {}, taxonomies: {}, post_types: {} };
const META = {
	code: '_ace_ad_offer_code',
	link: '_ace_ad_link',
	cta: '_ace_ad_cta',
	start: '_ace_ad_start',
	end: '_ace_ad_end',
	rel: '_ace_ad_rel',
	image: '_ace_ad_image_mode',
	rules: '_ace_ad_rules',
	css: '_ace_ad_css',
	collapse: '_ace_ad_collapse_to',
	variants: '_ace_ad_variants',
	variant: '_ace_ad_variant',
};

/** Put the Creative CSS into the editor canvas (iframe, else the main document), replacing the last copy. */
function applyLiveCss( css ) {
	const frame = document.querySelector( 'iframe[name="editor-canvas"]' )?.contentDocument;
	// No iframe (non-iframed editor): the canvas is the main document.
	[ frame || document ].forEach( ( doc ) => {
		if ( ! doc.head ) {
			return;
		}
		let el = doc.getElementById( 'ace-ad-css-live' );
		if ( ! el ) {
			el = doc.createElement( 'style' );
			el.id = 'ace-ad-css-live';
			doc.head.appendChild( el );
		}
		el.textContent = css || '';
	} );
}

/** "slug|Label" lines to options, matching Ace_Ads_Creative::variants(). */
function parseVariants( text ) {
	const out = [];
	String( text || '' ).split( /\r\n|\r|\n/ ).forEach( ( line ) => {
		const [ rawSlug, ...rest ] = line.split( '|' );
		const slug = ( rawSlug || '' ).trim().toLowerCase().replace( /[^a-z0-9_-]/g, '' );
		if ( slug && ! out.some( ( o ) => o.value === slug ) ) {
			out.push( { value: slug, label: rest.join( '|' ).trim() || slug } );
		}
	} );
	return out;
}

const TYPES_WITH_VALUES = {
	post_type: 'post_types',
	post_type_archive: 'post_types',
	taxonomy_archive: 'taxonomies',
	taxonomy_term: 'terms',
	post: 'posts',
	author: 'free',
};

const restBase = ( taxonomy ) => ( { category: 'categories', post_tag: 'tags' }[ taxonomy ] || taxonomy );

function useMeta() {
	const [ meta, setMeta ] = useEntityProp( 'postType', 'ace_ad', 'meta' );
	const set = ( key, value ) => setMeta( { ...meta, [ key ]: value } );
	return [ meta || {}, set ];
}

function OfferPanel() {
	const [ meta, set ] = useMeta();
	return (
		<PluginDocumentSettingPanel name="ace-ad-offer" title={ __( 'Offer', 'ace-ads-manager' ) } className="ace-ad-offer-panel">
			<VStack spacing={ 3 }>
				<Text variant="muted">{ __( 'The title is the headline and the content is the copy. An ad is live when published and inside its window.', 'ace-ads-manager' ) } <ExternalLink href={ CFG.guide_url }>{ __( 'Guide', 'ace-ads-manager' ) }</ExternalLink></Text>
				<TextControl label={ __( 'Offer code', 'ace-ads-manager' ) } value={ meta[ META.code ] || '' } onChange={ ( v ) => set( META.code, v ) } __nextHasNoMarginBottom />
				<TextControl label={ __( 'Link', 'ace-ads-manager' ) } type="url" value={ meta[ META.link ] || '' } onChange={ ( v ) => set( META.link, v ) } help={ __( 'No link, no button.', 'ace-ads-manager' ) } __nextHasNoMarginBottom />
				<TextControl label={ __( 'Call to action', 'ace-ads-manager' ) } value={ meta[ META.cta ] || '' } placeholder={ CFG.cta_default } onChange={ ( v ) => set( META.cta, v ) } __nextHasNoMarginBottom />
				<TextControl label={ __( 'Start', 'ace-ads-manager' ) } type="datetime-local" value={ meta[ META.start ] || '' } onChange={ ( v ) => set( META.start, v ) } help={ __( 'Empty starts immediately.', 'ace-ads-manager' ) } __nextHasNoMarginBottom />
				<TextControl label={ __( 'End', 'ace-ads-manager' ) } type="datetime-local" value={ meta[ META.end ] || '' } onChange={ ( v ) => set( META.end, v ) } help={ __( 'Empty runs until unpublished.', 'ace-ads-manager' ) } __nextHasNoMarginBottom />
				<SelectControl
					label={ __( 'Link rel', 'ace-ads-manager' ) }
					value={ meta[ META.rel ] || '' }
					options={ [
						{ value: '', label: __( 'Site default', 'ace-ads-manager' ) },
						{ value: 'nofollow', label: __( 'nofollow sponsored', 'ace-ads-manager' ) },
						{ value: 'follow', label: __( 'Follow (no nofollow)', 'ace-ads-manager' ) },
					] }
					onChange={ ( v ) => set( META.rel, v ) }
					help={ __( 'Paid placements should stay nofollow sponsored.', 'ace-ads-manager' ) }
					__nextHasNoMarginBottom
				/>
				<SelectControl
					label={ __( 'Format', 'ace-ads-manager' ) }
					help={ ( meta[ META.image ] || 'background' ) === 'creative' ? __( 'Build the ad from any blocks. The Link covers the whole creative, and the Call to action is its link text for screen readers and search engines (the title if empty).', 'ace-ads-manager' ) : undefined }
					value={ meta[ META.image ] || 'background' }
					options={ [
						{ value: 'background', label: __( 'Background behind the copy', 'ace-ads-manager' ) },
						{ value: 'above', label: __( 'Above the copy', 'ace-ads-manager' ) },
						{ value: 'only', label: __( 'Image only (banner)', 'ace-ads-manager' ) },
						{ value: 'creative', label: __( 'HTML creative: the content is the whole ad', 'ace-ads-manager' ) },
						{ value: 'none', label: __( 'Do not show', 'ace-ads-manager' ) },
					] }
					onChange={ ( v ) => set( META.image, v ) }
					__nextHasNoMarginBottom
				/>
				{ meta[ META.image ] === 'creative' && <CreativeFields meta={ meta } set={ set } /> }
			</VStack>
		</PluginDocumentSettingPanel>
	);
}

function CreativeFields( { meta, set } ) {
	const postId = useSelect( ( select ) => select( 'core/editor' ).getCurrentPostId(), [] );
	const ads = useSelect(
		( select ) =>
			select( 'core' ).getEntityRecords( 'postType', 'ace_ad', {
				per_page: 100,
				status: 'publish,draft,future,pending,private',
				_fields: 'id,title',
				context: 'edit',
			} ) || [],
		[]
	);
	const options = [ { value: '0', label: __( 'Does not collapse', 'ace-ads-manager' ) } ].concat(
		ads
			.filter( ( ad ) => ad.id !== postId )
			.map( ( ad ) => ( { value: String( ad.id ), label: ad.title?.raw || `#${ ad.id }` } ) )
	);
	const css = meta[ META.css ] || '';
	useEffect( () => {
		applyLiveCss( css );
		// The canvas iframe can mount after this runs; retry once it has had a moment.
		const t = setTimeout( () => applyLiveCss( css ), 800 );
		return () => clearTimeout( t );
	}, [ css ] );
	const variantOptions = parseVariants( meta[ META.variants ] );
	return (
		<>
			<SelectControl
				label={ __( 'Visitors can collapse it to', 'ace-ads-manager' ) }
				value={ String( meta[ META.collapse ] || 0 ) }
				options={ options }
				onChange={ ( v ) => set( META.collapse, parseInt( v, 10 ) || 0 ) }
				help={ __( 'Adds a button that swaps this ad for a slimmer one (e.g. a slimline). The choice is remembered.', 'ace-ads-manager' ) }
				__nextHasNoMarginBottom
			/>
			<TextareaControl
				label={ __( 'Creative CSS', 'ace-ads-manager' ) }
				value={ meta[ META.css ] || '' }
				onChange={ ( v ) => set( META.css, v ) }
				rows={ 8 }
				className="ace-ad-css-field"
				help={ __( 'Layout for the blocks in this ad, printed only where the ad shows. Scope every rule to a class on the ad’s outer Group block.', 'ace-ads-manager' ) }
				__nextHasNoMarginBottom
			/>
			<TextareaControl
				label={ __( 'Variants', 'ace-ads-manager' ) }
				value={ meta[ META.variants ] || '' }
				onChange={ ( v ) => set( META.variants, v ) }
				rows={ 3 }
				help={ __( 'One per line as slug|Label. The chosen variant is added as a class so Creative CSS can restyle the same blocks.', 'ace-ads-manager' ) }
				__nextHasNoMarginBottom
			/>
			{ variantOptions.length > 0 && (
				<SelectControl
					label={ __( 'Default variant', 'ace-ads-manager' ) }
					value={ meta[ META.variant ] || '' }
					options={ [ { value: '', label: __( 'None', 'ace-ads-manager' ) }, ...variantOptions ] }
					onChange={ ( v ) => set( META.variant, v ) }
					help={ __( 'Shown unless an ad setup picks another.', 'ace-ads-manager' ) }
					__nextHasNoMarginBottom
				/>
			) }
		</>
	);
}

function TermPicker( { values, onChange } ) {
	const taxonomies = Object.entries( CFG.taxonomies );
	const [ taxonomy, setTaxonomy ] = useState( taxonomies[ 0 ]?.[ 0 ] || 'category' );
	const [ search, setSearch ] = useState( '' );
	const found = useSelect( ( select ) => {
		if ( search.length < 2 ) return [];
		return select( 'core' ).getEntityRecords( 'taxonomy', taxonomy, { search, per_page: 20, _fields: 'id,name' } ) || [];
	}, [ taxonomy, search ] );
	const chosen = useSelect( ( select ) => values.map( ( v ) => {
		const [ tax, id ] = v.split( ':' );
		const record = select( 'core' ).getEntityRecord( 'taxonomy', tax, parseInt( id, 10 ) );
		return { value: v, label: record ? `${ CFG.taxonomies[ tax ] || tax }: ${ record.name }` : v };
	} ), [ values ] );
	return (
		<VStack spacing={ 2 }>
			{ chosen.map( ( c ) => (
				<HStack key={ c.value } justify="space-between">
					<Text>{ c.label }</Text>
					<Button size="small" variant="tertiary" isDestructive onClick={ () => onChange( values.filter( ( v ) => v !== c.value ) ) }>{ __( 'Remove', 'ace-ads-manager' ) }</Button>
				</HStack>
			) ) }
			<VStack spacing={ 1 }>
				<SelectControl label={ __( 'Taxonomy', 'ace-ads-manager' ) } hideLabelFromVision value={ taxonomy } options={ taxonomies.map( ( [ value, label ] ) => ( { value, label } ) ) } onChange={ setTaxonomy } __nextHasNoMarginBottom />
				<ComboboxControl
					label={ __( 'Add term', 'ace-ads-manager' ) }
					hideLabelFromVision
					value={ null }
					options={ found.map( ( t ) => ( { value: `${ taxonomy }:${ t.id }`, label: t.name } ) ) }
					onFilterValueChange={ setSearch }
					onChange={ ( v ) => { if ( v && ! values.includes( v ) ) onChange( [ ...values, v ] ); } }
					placeholder={ __( 'Search…', 'ace-ads-manager' ) }
					__nextHasNoMarginBottom
				/>
			</VStack>
		</VStack>
	);
}

function PostPicker( { values, onChange } ) {
	const [ search, setSearch ] = useState( '' );
	const found = useSelect( ( select ) => {
		if ( search.length < 2 ) return [];
		return select( 'core' ).getEntityRecords( 'postType', 'post', { search, per_page: 20, _fields: 'id,title' } ) || [];
	}, [ search ] );
	return (
		<VStack spacing={ 2 }>
			{ values.map( ( v ) => (
				<HStack key={ v } justify="space-between">
					<Text>#{ v }</Text>
					<Button size="small" variant="tertiary" isDestructive onClick={ () => onChange( values.filter( ( x ) => x !== v ) ) }>{ __( 'Remove', 'ace-ads-manager' ) }</Button>
				</HStack>
			) ) }
			<ComboboxControl
				label={ __( 'Add post', 'ace-ads-manager' ) }
				hideLabelFromVision
				value={ null }
				options={ found.map( ( p ) => ( { value: String( p.id ), label: p.title?.rendered || `#${ p.id }` } ) ) }
				onFilterValueChange={ setSearch }
				onChange={ ( v ) => { if ( v && ! values.includes( v ) ) onChange( [ ...values, v ] ); } }
				placeholder={ __( 'Search posts…', 'ace-ads-manager' ) }
				__nextHasNoMarginBottom
			/>
		</VStack>
	);
}

function Values( { target, onChange } ) {
	const kind = TYPES_WITH_VALUES[ target.type ];
	const toggle = ( v ) => onChange( target.values.includes( v ) ? target.values.filter( ( x ) => x !== v ) : [ ...target.values, v ] );
	if ( kind === 'post_types' || kind === 'taxonomies' ) {
		const source = kind === 'post_types' ? CFG.post_types : CFG.taxonomies;
		return (
			<VStack spacing={ 1 }>
				{ Object.entries( source ).map( ( [ value, label ] ) => (
					<CheckboxControl key={ value } label={ label } checked={ target.values.includes( value ) } onChange={ () => toggle( value ) } __nextHasNoMarginBottom />
				) ) }
			</VStack>
		);
	}
	if ( kind === 'terms' ) return <TermPicker values={ target.values } onChange={ onChange } />;
	if ( kind === 'posts' ) return <PostPicker values={ target.values } onChange={ onChange } />;
	if ( kind === 'free' ) return <TextControl label={ __( 'Author ids (empty = any)', 'ace-ads-manager' ) } value={ target.values.join( ',' ) } onChange={ ( v ) => onChange( v.split( ',' ).map( ( s ) => s.trim() ).filter( Boolean ) ) } __nextHasNoMarginBottom />;
	return null;
}

function RuleCard( { rule, index, update, remove } ) {
	const slots = Object.entries( CFG.slots ).map( ( [ value, label ] ) => ( { value, label } ) );
	const types = Object.entries( CFG.target_types ).map( ( [ value, label ] ) => ( { value, label } ) );
	const setTarget = ( i, patch ) => update( { ...rule, targets: rule.targets.map( ( t, j ) => ( j === i ? { ...t, ...patch } : t ) ) } );
	return (
		<Card size="small">
			<CardHeader>
				<Text weight={ 600 }>{ sprintf( __( 'Rule %d', 'ace-ads-manager' ), index + 1 ) }</Text>
				<Button size="small" variant="tertiary" isDestructive onClick={ remove }>{ __( 'Delete', 'ace-ads-manager' ) }</Button>
			</CardHeader>
			<CardBody>
				<VStack spacing={ 3 }>
					<HStack>
						<SelectControl label={ __( 'Slot', 'ace-ads-manager' ) } value={ rule.slot } options={ slots } onChange={ ( v ) => update( { ...rule, slot: v } ) } __nextHasNoMarginBottom />
						<NumberControl label={ __( 'Priority', 'ace-ads-manager' ) } value={ rule.priority } onChange={ ( v ) => update( { ...rule, priority: parseInt( v, 10 ) || 0 } ) } __nextHasNoMarginBottom />
					</HStack>
					<Text variant="muted">{ __( 'Show when ALL of these match:', 'ace-ads-manager' ) }</Text>
					{ rule.targets.map( ( target, i ) => (
						<VStack key={ i } spacing={ 2 } className="ace-ad-target">
							<HStack>
								<CheckboxControl label={ __( 'Except', 'ace-ads-manager' ) } checked={ !! target.negate } onChange={ ( v ) => setTarget( i, { negate: v } ) } __nextHasNoMarginBottom />
								<SelectControl value={ target.type } options={ types } onChange={ ( v ) => setTarget( i, { type: v, values: [] } ) } __nextHasNoMarginBottom />
								<Button size="small" variant="tertiary" isDestructive onClick={ () => update( { ...rule, targets: rule.targets.length > 1 ? rule.targets.filter( ( _, j ) => j !== i ) : [ { type: 'everywhere', values: [] } ] } ) }>{ __( 'Remove', 'ace-ads-manager' ) }</Button>
							</HStack>
							<Values target={ target } onChange={ ( values ) => setTarget( i, { values } ) } />
						</VStack>
					) ) }
					<Button variant="secondary" size="small" onClick={ () => update( { ...rule, targets: [ ...rule.targets, { type: 'taxonomy_term', values: [] } ] } ) }>{ __( '+ Add target', 'ace-ads-manager' ) }</Button>
					<HStack>
						<TextControl label={ __( 'Loop item', 'ace-ads-manager' ) } value={ rule.loop_index } placeholder="3 or 3n" onChange={ ( v ) => update( { ...rule, loop_index: v.replace( /[^0-9n]/g, '' ) } ) } __nextHasNoMarginBottom />
						<TextControl label={ __( 'Inside block', 'ace-ads-manager' ) } value={ rule.parent_block } placeholder="core/group" onChange={ ( v ) => update( { ...rule, parent_block: v.trim() } ) } __nextHasNoMarginBottom />
					</HStack>
					{ rule.slot === 'in-content' && (
						<NumberControl label={ __( 'After paragraphs (0 = default)', 'ace-ads-manager' ) } min={ 0 } value={ rule.after_paragraphs } onChange={ ( v ) => update( { ...rule, after_paragraphs: parseInt( v, 10 ) || 0 } ) } __nextHasNoMarginBottom />
					) }
				</VStack>
			</CardBody>
		</Card>
	);
}

function RulesPanel() {
	const [ meta, set ] = useMeta();
	const rules = useMemo( () => ( Array.isArray( meta[ META.rules ] ) ? meta[ META.rules ] : [] ), [ meta ] );
	const setRules = ( next ) => set( META.rules, next );
	const newRule = () => ( { slot: Object.keys( CFG.slots )[ 0 ] || 'top', priority: 10, targets: [ { type: 'everywhere', values: [] } ], loop_index: '', parent_block: '', after_paragraphs: 0 } );
	return (
		<PluginDocumentSettingPanel name="ace-ad-rules" title={ __( 'Placement rules', 'ace-ads-manager' ) } className="ace-ad-rules-panel">
			<VStack spacing={ 3 }>
				<Text variant="muted">{ __( 'Each rule places this ad into a slot when every target matches. Highest priority wins, then the more specific rule.', 'ace-ads-manager' ) } <ExternalLink href={ CFG.rules_guide_url }>{ __( 'Guide', 'ace-ads-manager' ) }</ExternalLink></Text>
				{ ! rules.length && <Notice status="warning" isDismissible={ false }>{ __( 'No rules yet: this ad will only show where it is pinned in an Ad block.', 'ace-ads-manager' ) }</Notice> }
				{ rules.map( ( rule, i ) => (
					<RuleCard key={ i } rule={ rule } index={ i } update={ ( r ) => setRules( rules.map( ( x, j ) => ( j === i ? r : x ) ) ) } remove={ () => setRules( rules.filter( ( _, j ) => j !== i ) ) } />
				) ) }
				<Button variant="secondary" onClick={ () => setRules( [ ...rules, newRule() ] ) }>{ __( '+ Add rule', 'ace-ads-manager' ) }</Button>
				{ CFG.overview_url && <ExternalLink href={ CFG.overview_url }>{ __( 'See every placement', 'ace-ads-manager' ) }</ExternalLink> }
			</VStack>
		</PluginDocumentSettingPanel>
	);
}

registerPlugin( 'ace-ads-editor', {
	render: () => (
		<>
			<OfferPanel />
			<RulesPanel />
		</>
	),
} );
