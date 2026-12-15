<?php

namespace Rtcl\Services\FormBuilder;

use Rtcl\Helpers\Functions;
use Rtcl\Resources\Options;

class FBField {

	const PRESET = 'preset';
	const CUSTOM = 'custom';
	const SECTIONS = 'sections';

	/**
	 * Group element registered by the Job Manager addon (apply form switch, external URL, button text).
	 * Addons check this constant to know the React form builder can render it.
	 */
	const ELEMENT_JOB_APPLICATION = 'job_application';

	protected $listing_id;

	protected $_field;

	protected $_uuid;
	protected $_is_custom;
	protected $_element;
	protected $_options;
	protected $_value;
	protected $_name;
	protected $_icon;
	protected $_label;
	protected $_slField;
	protected $_isFilterable;
	protected $_isArchiveViewAble;
	protected $_isSingleViewAble;
	protected $_logics;

	public function __construct( array $field ) {
		$this->_field             = $field;
		$this->_element           = ! empty( $field['element'] ) ? $field['element'] : '';
		$this->_uuid              = ! empty( $field['uuid'] ) ? $field['uuid'] : '';
		$this->_icon              = ! empty( $field['icon'] ) ? $field['icon'] : '';
		$this->_options           = ! empty( $field['options'] ) ? $field['options'] : '';
		$this->_is_custom         = empty( $field['preset'] );
		$this->_name              = ! empty( $field['name'] ) ? $field['name'] : '';
		$this->_value             = ! empty( $field['value'] ) ? $field['value'] : '';
		$this->_label             = ! empty( $field['label'] ) ? $field['label'] : '';
		$this->_isFilterable      = ! empty( $field['filterable'] );
		$this->_isSingleViewAble  = ! empty( $field['single_view'] );
		$this->_isArchiveViewAble = ! empty( $field['archive_view'] );
		$this->_logics            = ! empty( $field['logics'] ) ? $field['logics'] : '';
	}

	public function getField() {
		return $this->_field;
	}

	public function getLogics() {
		return $this->_logics;
	}

	/**
	 * @return mixed|string
	 */
	public function getElement() {
		return $this->_element;
	}

	/**
	 * @return mixed|string
	 */
	public function getIconData() {
		return $this->_icon;
	}

	/**
	 * @return mixed|string
	 */
	public function getIconHtml() {
		$iconHtml = '';
		$icon     = $this->getIconData();
		if ( ! empty( $icon ) ) {
			if ( ! empty( $icon['type'] ) && 'class' === $icon['type'] && ! empty( $icon['class'] ) ) {
				$iconHtml .= sprintf( '<div class="rtcl-field-icon"><i class="%s"></i></div>', esc_attr( $icon['class'] ) );
			}
		}

		return $iconHtml;
	}


	/**
	 * @return mixed|array
	 */
	public function getOptions() {
		return $this->_options;
	}


	/**
	 * @return mixed|array
	 */
	public function getData( $key, $default = null ) {
		return $this->_field[ $key ] ?? $default;
	}

	/**
	 * @return mixed
	 */
	public function getName() {
		return $this->_name;
	}

	/**
	 * @return mixed
	 */
	public function getUuid() {
		return $this->_uuid;
	}

	/**
	 * @return mixed
	 */
	public function getMetaKey() {
		if ( $this->_is_custom ) {
			return $this->getName();
		}
	}

	/**
	 * @return mixed
	 */
	public function getLabel() {
		return $this->_label;
	}

	/**
	 * @param int $listing_id Optional. Applies the listing's own Url "link options" when given.
	 *
	 * @return bool
	 */
	public function getNofollow( $listing_id = 0 ) {
		// The Website field has always been nofollow; its "dofollow" option opts out.
		if ( 'website' === $this->_element ) {
			return empty( $this->_field['dofollow'] );
		}

		return $this->getLinkOptions( $listing_id )['nofollow'];
	}

	/**
	 * @param int $listing_id Optional. Applies the listing's own Url "link options" when given.
	 *
	 * @return mixed
	 */
	public function getTarget( $listing_id = 0 ) {
		if ( 'url' === $this->_element && $listing_id ) {
			return $this->getLinkOptions( $listing_id )['new_window'] ? '_blank' : '';
		}

		return ! empty( $this->_field['target'] ) ? $this->_field['target'] : '';
	}

	/**
	 * Url field link options: the listing's saved gear choice, else the field's own settings.
	 *
	 * @param int $listing_id
	 *
	 * @return array{new_window: bool, nofollow: bool}
	 */
	public function getLinkOptions( $listing_id = 0 ) {
		$options = [
			'new_window' => ! empty( $this->_field['target'] ) && '_blank' === $this->_field['target'],
			'nofollow'   => ! empty( $this->_field['nofollow'] ),
		];
		if ( $listing_id && 'url' === $this->_element && $this->_uuid ) {
			$saved = get_post_meta( $listing_id, '_rtcl_url_link_options', true );
			if ( is_array( $saved ) && ! empty( $saved[ $this->_uuid ] ) && is_array( $saved[ $this->_uuid ] ) ) {
				foreach ( $options as $key => $value ) {
					if ( isset( $saved[ $this->_uuid ][ $key ] ) ) {
						$options[ $key ] = (bool) $saved[ $this->_uuid ][ $key ];
					}
				}
			}
		}

		return apply_filters( 'rtcl_fb_url_link_options', $options, $this, $listing_id );
	}

	/**
	 * @return string|array|null
	 */
	public function getDefaultValue() {
		if ( $this->_element == 'checkbox' ) {
			return ! empty( $this->_value ) && is_array( $this->_value ) ? array_map( 'trim', $this->_value ) : [];
		} else {
			return ! empty( $this->_value ) ? trim( $this->_value ) : null;
		}
	}


	/**
	 * @param  integer  $listing_id
	 *
	 * @return array|mixed
	 */
	public function getValue( $listing_id ) {
		$element = $this->getElement();
		$metaKey = $this->getMetaKey();
		if ( ! Functions::meta_exist( $listing_id, $this->getMetaKey() ) && 'date' != $element ) {
			$value = $this->getDefaultValue();
		} else {
			if ( 'checkbox' == $element ) {
				$value = get_post_meta( $listing_id, $this->getMetaKey() );
			} elseif ( 'url' == $this->getElement() ) {
				$value = get_post_meta( $listing_id, $this->getMetaKey(), true );
			} elseif ( 'date' == $element ) {
				$dateType   = $this->getData( 'date_type', 'single' );
				$dateFormat = $this->getData( 'date_format', 'Y-d-m H:i' );
				if ( 'range' === $dateType ) {
					$value = [
						'start' => get_post_meta( $listing_id, $metaKey . '_start', true ),
						'end'   => get_post_meta( $listing_id, $metaKey . '_end', true ),
					];

					$value['start'] = ! empty( $value['start'] ) ? gmdate( $dateFormat, strtotime( $value['start'] ) ) : null;
					$value['end']   = ! empty( $value['end'] ) ? gmdate( $dateFormat, strtotime( $value['end'] ) ) : null;
				} else {
					$value = get_post_meta( $listing_id, $metaKey, true );
					$value = ! empty( $value ) ? gmdate( $dateFormat, strtotime( $value ) ) : '';
				}
			} elseif ( 'file' == $element ) {
				$value = FBHelper::getFieldAttachmentFiles( $listing_id, $this->_field );
			} else {
				if ( empty( $this->getData( 'multiple' ) ) ) {
					$value = get_post_meta( $listing_id, $metaKey, true );
				} else {
					$value = get_post_meta( $listing_id, $metaKey );
				}
			}
		}

		return apply_filters( 'rtcl_fb_get_field_value', $value, $this );
	}

	/**
	 * @param  int  $listing_id  Listing id
	 *
	 * @return array|mixed|string|null
	 */
	public function getFormattedCustomFieldValue( int $listing_id ) {
		$value = $this->getValue( $listing_id );
		if ( 'url' == $this->getElement() && filter_var( $value, FILTER_VALIDATE_URL ) ) {
			$value = esc_url( $value );
		} elseif ( 'date' == $this->getElement() ) {
			if ( 'range' === $this->getDateType() ) {
				$start = ! empty( $value['start'] ) ? $value['start'] : null;
				$end   = ! empty( $value['end'] ) ? $value['end'] : null;
				$value = $end ? $start . " - " . $end : $start;
			}
		}

		return apply_filters( 'rtcl_fb_formatted_custom_field_value', $value, $this );
	}

	public function getDateType(): string {
		return $this->getData( 'date_type', 'single' );
	}

	public function getDateFormat() {
		return $this->getData( 'date_format', 'Y-d-m H:i' );
	}

	public function getDateFormatType(): string {
		$dateFormat = $this->getDateFormat();
		if ( in_array( $dateFormat, [ 'h:i A', 'H:i' ] ) ) {
			return 'TIME';
		}
		if ( strpos( $dateFormat, 'h:i A' ) !== false || strpos( $dateFormat, 'H:i' ) !== false ) {
			return 'DATETIME';
		}

		return 'DATE';
	}

	public function getDateFilterDateType(): string {
		return $this->getData( 'filterable_date_type', 'single' );
	}

	/**
	 * @return bool
	 */
	public function isFilterable(): bool {
		return $this->_isFilterable;
	}

	/**
	 * @return bool
	 */
	public function isListable(): bool {
		return $this->isArchiveViewAble();
	}

	/**
	 * @return bool
	 */
	public function isArchiveViewAble(): bool {
		return $this->_isArchiveViewAble;
	}

	/**
	 * @return bool
	 */
	public function isSingleViewAble(): bool {
		return $this->_isSingleViewAble;
	}


	public function getDateFieldOptions( $data = [] ) {
		$dateType   = $this->getData( 'date_type', 'single' );
		$dateFormat = $this->getData( 'date_format', 'Y-m-d H:i' );
		$format     = Options::phpToMomentFormat( $dateFormat );

		$options = wp_parse_args( $data, [
			'singleDatePicker' => $dateType === 'single',
			'showDropdowns'    => true,
			'timePicker'       => false !== strpos( $dateFormat, 'h:i A' ) || false !== strpos( $dateFormat, 'H:i' ) || false !== strpos( $dateFormat, 'h:i a' ),
			'timePicker24Hour' => false !== strpos( $dateFormat, 'H:i' ),
			'locale'           => array_merge( LocalizedString::date_range_picker_locale(), [
				'format' => $format,
			] ),
		] );

		return apply_filters( 'rtcl_custom_field_date_options', $options, $this );
	}

	/**
	 * @param  array  $catIds  Current category
	 * @param  array  $data  All from data fields
	 *
	 * @return boolean
	 */
	public function isValidCategoryCondition( $catIds, array &$data ) {
		$catIds       = is_array( $catIds ) ? $catIds : [ $catIds ];
		$presetFields = ! empty( $data[ FBField::PRESET ] ) ? $data[ FBField::PRESET ] : [];

		// check is validate for section condition
		$sections = ! empty( $data[ FBField::SECTIONS ] ) ? $data[ FBField::SECTIONS ] : [];
		if ( ! empty( $sections ) ) {
			foreach ( $sections as $sectionIndex => $section ) {
				if ( empty( $section['logics']['status'] ) || empty( $section['logics']['conditions'] ) ) {
					continue;
				}

				// Casing loop
				if ( isset( $data[ FBField::SECTIONS ][ $sectionIndex ]['fieldsIds'] ) ) {
					$fieldsIds = $data[ FBField::SECTIONS ][ $sectionIndex ]['fieldsIds'];
				} else {
					$fieldsIds = [];
					if ( ! empty( $section['containers'] ) ) {
						foreach ( $section['containers'] as $column ) {
							if ( ! empty( $column['fields'] ) && is_array( $column['fields'] ) ) {
								$fieldsIds = array_merge( $fieldsIds, $column['fields'] );
							}
						}
					}
					$data[ FBField::SECTIONS ][ $sectionIndex ]['fieldsIds'] = $fieldsIds;
				}

				if ( ! in_array( $this->_uuid, $fieldsIds ) ) {
					continue;
				}

				// Casing loop
				if ( isset( $data[ FBField::SECTIONS ][ $sectionIndex ]['catValidation'] ) ) {
					if ( $data[ FBField::SECTIONS ][ $sectionIndex ]['catValidation'] === true ) {
						continue;
					}
					if ( $data[ FBField::SECTIONS ][ $sectionIndex ]['catValidation'] === false ) {
						return false;
					}
				}

				$relation  = ! empty( $section['logics']['relation'] ) && $section['logics']['relation'] === 'and' ? 'and' : 'or';
				$validate  = [];
				$cacheCats = [];
				foreach ( $section['logics']['conditions'] as $condition ) {
					if ( empty( $condition['fieldId'] ) || empty( $condition['operator'] ) || empty( $presetFields[ $condition['fieldId'] ] ) || 'category' !== $presetFields[ $condition['fieldId'] ]['element'] ) {
						continue;
					}
					$value   = absint( $condition['value'] );
					$_catIds = [];
					if ( $value ) {
						if ( ! isset( $cacheCats[ $value ] ) ) {
							$childTerms          = get_term_children( $value, rtcl()->category );
							$_catIds             = ! is_wp_error( $childTerms ) ? $childTerms : [];
							$_catIds[]           = $value;
							$cacheCats[ $value ] = $_catIds;
						} else {
							$_catIds = $cacheCats[ $value ];
						}
					}
					if ( $condition['operator'] === 'empty' ) {
						$validate[] = empty( $catIds );
					} elseif ( $condition['operator'] === 'notEmpty' ) {
						$validate[] = ! empty( $catIds );
					} elseif ( in_array( $condition['operator'], [ 'contains', '=' ] ) ) {
						$common     = array_intersect( $catIds, $_catIds );
						$validate[] = empty( $value ) || count( $common ) > 0;
					} elseif ( in_array( $condition['operator'], [ 'doNotContains', '!=' ] ) ) {
						$common     = array_intersect( $catIds, $_catIds );
						$validate[] = empty( $value ) || empty( $catIds ) || count( $common ) == 0;
					}
				}

				if ( empty( $validate ) ) {
					$data[ FBField::SECTIONS ][ $sectionIndex ]['catValidation'] = true;
					continue;
				}

				if ( $relation === 'and' && in_array( false, $validate, true ) ) {
					$data[ FBField::SECTIONS ][ $sectionIndex ]['catValidation'] = false;

					return false;
				}
				if ( $relation === 'or' && ! in_array( true, $validate, true ) ) {
					$data[ FBField::SECTIONS ][ $sectionIndex ]['catValidation'] = false;

					return false;
				}
				$data[ FBField::SECTIONS ][ $sectionIndex ]['catValidation'] = true;
			}
		}


		if ( ! empty( $this->_logics['status'] ) && ! empty( $this->_logics['conditions'] ) ) {
			$relation  = ! empty( $this->_logics['relation'] ) && $this->_logics['relation'] === 'and' ? 'and' : 'or';
			$validate  = [];
			$cacheCats = [];
			foreach ( $this->_logics['conditions'] as $condition ) {
				if ( empty( $condition['fieldId'] ) || empty( $condition['operator'] ) || empty( $presetFields[ $condition['fieldId'] ] ) || 'category' !== $presetFields[ $condition['fieldId'] ]['element'] ) {
					continue;
				}
				$value   = absint( $condition['value'] );
				$_catIds = [];
				if ( $value ) {
					if ( ! isset( $cacheCats[ $value ] ) ) {
						$childTerms          = get_term_children( $value, rtcl()->category );
						$_catIds             = ! is_wp_error( $childTerms ) ? $childTerms : [];
						$_catIds[]           = $value;
						$cacheCats[ $value ] = $_catIds;
					} else {
						$_catIds = $cacheCats[ $value ];
					}
				}
				if ( $condition['operator'] === 'empty' ) {
					$validate[] = empty( $catIds );
				} elseif ( $condition['operator'] === 'notEmpty' ) {
					$validate[] = ! empty( $catIds );
				} elseif ( in_array( $condition['operator'], [ 'contains', '=' ] ) ) {
					$common     = array_intersect( $catIds, $_catIds );
					$validate[] = empty( $value ) || count( $common ) > 0;
				} elseif ( in_array( $condition['operator'], [ 'doNotContains', '!=' ] ) ) {
					$common     = array_intersect( $catIds, $_catIds );
					$validate[] = empty( $value ) || empty( $catIds ) || count( $common ) == 0;
				}
			}

			if ( empty( $validate ) ) {
				return true;
			}

			if ( $relation === 'and' ) {
				return ! in_array( false, $validate, true );
			} else {
				return in_array( true, $validate, true );
			}
		}


		return true;
	}

	/**
	 * @return array
	 */
	public function getSlField() {
		return $this->_slField;
	}

	/**
	 * @param  array  $slField
	 */
	public function setSlField( array $slField ): void {
		$this->_slField = $slField;
	}

	public function getOptionLabel( $value, $options = [] ) {
		if ( empty( $options ) || empty( $value ) ) {
			return null;
		}

		foreach ( $options as $option ) {
			if ( isset( $option['value'] ) && $option['value'] === $value ) {
				return $option['label'] ?? null;
			}
		}

		return $value;
	}
}