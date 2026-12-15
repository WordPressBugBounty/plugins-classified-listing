<?php

namespace Rtcl\Services\FormBuilder;

use DateTime;
use InvalidArgumentException;
use Rtcl\Database\Eloquent\Model;
use Rtcl\Helpers\Functions;
use Rtcl\Helpers\Str;
use Rtcl\Helpers\Utility;
use Rtcl\Models\Form\Form;
use Rtcl\Models\Listing;
use Rtcl\Resources\Options;

class FBHelper {

	/**
	 * @param $id
	 *
	 * @return mixed|Form|null
	 */
	public static function getFormById( $id ) {
		$form = $id ? Form::query()->find( $id ) : null;

		$_form = apply_filters( 'rtcl_fb_form', $form );

		if ( is_a( $_form, Form::class ) ) {
			return $_form;
		}

		return null;
	}

	/**
	 * @param Listing $listing
	 * @return bool
	 */
	public static function isEnableSingleBuilder( $listing ): bool {
		if ( !is_a( $listing, Listing::class ) ) {
			return false;
		}
		if ( ( $form = $listing->getForm() ) && ( $singleLayout = $form->getSingleLayout() ) && !empty( $singleLayout['settings']['active'] ) && !empty( $form->getSingleLayoutRows() ) ) {
			return true;
		}
		return false;
	}

	/**
	 * @param $slug
	 *
	 * @return mixed|Form|null
	 */
	public static function getFormBySlug( $slug ) {
		$form = $slug ? Form::query()->find( $slug, 'slug' ) : null;

		$_form = apply_filters( 'rtcl_fb_form', $form );

		if ( is_a( $_form, Form::class ) ) {
			return $_form;
		}

		return null;
	}


	/**
	 * @return bool
	 */
	public static function isEnabled(): bool {
		return !empty( self::getOption( 'active' ) );
	}

	/**
	 * @param Str $slug
	 * @param int $exceptFormId
	 *
	 * @return mixed|string
	 */
	public static function getUniqueSlug( $slug, int $exceptFormId = 0 ) {
		$tempSlug = sanitize_title( $slug );
		while ( !self::isUniqueSlug( $tempSlug, $exceptFormId ) ) {
			$forms = Form::query()->where( 'slug', 'LIKE', '%' . $tempSlug . '%' )->where( 'id', '!=', $exceptFormId )->get();
			if ( !empty( $forms ) ) {
				$tempSlug = $tempSlug . '-' . $forms->count();
			} else {
				$tempSlug = $tempSlug . '-1';
			}
		}

		return $tempSlug;
	}

	/**
	 * @param string $slug
	 * @param int $exceptFormId
	 *
	 * @return bool
	 */
	public static function isUniqueSlug( $slug, int $exceptFormId = 0 ): bool {
		$forms = Form::query()->where( 'slug', '=', $slug )->where( 'id', '!=', $exceptFormId )->one();

		return empty( $forms );
	}

	public static function isUniqueTitle( $title, int $exceptFormId = 0 ): bool {
		$form = Form::query()->where( 'title', '=', $title )->where( 'id', '!=', $exceptFormId )->one();

		return empty( $form );
	}

	/**
	 * User-facing message shown when an incompatible (pre-6.0) form export is imported.
	 *
	 * Defined once here so the backend guard (import handler) and the frontend guard
	 * (import modal, via rtclFB.i18n.admin.import_incompatible) never drift apart.
	 *
	 * @return string
	 */
	public static function importIncompatibleMessage(): string {
		return __( 'This form was exported from an older, incompatible version of Classified Listing. Please re-export it from an updated site before importing.', 'classified-listing' );
	}

	/**
	 * Detect a legacy (pre-6.0) exported form structure.
	 *
	 * The 6.0 form migration (FormsMigration600) renamed every section's field-column list
	 * `columns` → `containers`. A legacy export therefore still carries `columns` on a section
	 * and has no `containers`; a current/migrated export always uses `containers`. Sections are
	 * a required part of every importable form, so this is the single most reliable discriminator
	 * and never false-positives on a current-structure form (whose sections never carry `columns`).
	 * Deliberately does NOT key off `single_layout` — that column is nullable, so a valid new form
	 * with an empty single_layout must not be flagged as legacy.
	 *
	 * @param array $formItem One decoded form object from an import payload.
	 *
	 * @return bool True when the form uses the legacy structure.
	 */
	public static function isLegacyFormStructure( array $formItem ): bool {
		$sections = ! empty( $formItem['sections'] ) && is_array( $formItem['sections'] ) ? $formItem['sections'] : [];
		foreach ( $sections as $section ) {
			if ( is_array( $section ) && array_key_exists( 'columns', $section ) && ! array_key_exists( 'containers', $section ) ) {
				return true;
			}
		}

		return false;
	}

	public static function getFileFieldData( $listing_id, $meta_key ) {

		$attachmentIds = get_post_meta( $listing_id, $meta_key, true );
		$attachmentIds = empty( $attachmentIds ) || !is_array( $attachmentIds ) ? [] : $attachmentIds;
		if ( !empty( $existingFiles ) ) {
			$files = get_posts( [
				'post_type'        => 'attachment',
				'suppress_filters' => false,
				'post__in'         => $attachmentIds
			] );

			return $files;
		}

		return [];
	}

	public static function getAttachmentFile( $attachment_id ) {
		$data = null;
		if ( !empty( $attachment_id ) ) {
			$attachment = get_post( $attachment_id );
			if ( $attachment ) {
				$data = [
					'uid'       => $attachment->ID,
					'status'    => 'done',
					'url'       => $attachment->guid,
					'listingId' => $attachment->post_parent,
					'name'      => basename( $attachment->guid ),
					'meta'      => get_post_meta( $attachment->ID, '_wp_attachment_metadata', true ),
					'mime_type' => $attachment->post_mime_type
				];
			}
		}

		return apply_filters( 'rtcl_fb_get_attachment_file', $data, $attachment_id );
	}

	public static function getFieldAttachmentFiles( $listing_id, $field, $attachmentIds = null, $repeater = null ) {
		if ( empty( $repeater ) && !is_array( $attachmentIds ) ) {
			$name = !empty( $field['name'] ) ? $field['name'] : '';
			$attachmentIds = get_post_meta( $listing_id, $name, true );
			$attachmentIds = !empty( $attachmentIds ) && is_array( $attachmentIds ) ? $attachmentIds : [];
		}

		$files = [];

		if ( is_array( $attachmentIds ) && !empty( $attachmentIds ) ) {
			$attachments = get_children( [
				'post_parent'    => $listing_id,
				'post_type'      => 'attachment',
				'post__in'       => $attachmentIds,
				'orderby'        => 'post__in',
				'posts_per_page' => -1,
				'post_status'    => 'inherit',
				'meta_query'     => [ // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
									  [
										  'key'     => '_rtcl_attachment_type',
										  'value'   => 'file',
										  'compare' => '='
									  ]
				]
			] );

			if ( !empty( $attachments ) ) {
				foreach ( $attachments as $attachment ) {
					$files[] = self::getAttachmentFile( $attachment );
				}
			}
		}

		return apply_filters( 'rtcl_fb_get_field_attachment_files', $files, $listing_id, $field );
	}


	/**
	 * @param int $listing_id
	 * @param Form | null $form
	 *
	 * @return null|array
	 */
	public static function getFormData( $listing_id, $form ) {
		$formData = [];
		if ( empty( $listing_id ) ) {
			return null;
		}

		$listing = rtcl()->factory->get_listing( $listing_id );
		if ( empty( $listing ) ) {
			return null;
		}

		if ( !is_a( $form, Form::class ) ) {
			$form_id = absint( get_post_meta( $listing_id, '_rtcl_form_id', true ) );
			if ( empty( $form_id ) ) {
				return null;
			}
			$form = Form::query()->find( $form_id );
		}

		if ( empty( $form ) || empty( $fields = $form->fields ) ) {
			return null;
		}

		foreach ( $form->fields as $fieldUuid => $field ) {
			if ( empty( $field ) || empty( $field['name'] ) || empty( AvailableFields::get()[$field['element']] ) ) {
				continue;
			}
			$name = $field['name'];
			$element = $field['element'];
			$value = null;
			if ( isset( $field['preset'] ) && 1 == $field['preset'] ) {
				if ( 'title' === $element ) {
					$value = $listing->get_listing()->post_title;
				} elseif ( 'description' === $element ) {
					$content = $listing->get_listing()->post_content;
					// A plain textarea shows raw entities (&amp;, &nbsp;, …); the WP
					// editor decodes them itself, so only decode for the textarea case.
					$value = ( ! empty( $field['editor_type'] ) && 'wp_editor' === $field['editor_type'] )
						? $content
						: self::decodeHtmlEntitiesForEdit( $content );
				} elseif ( 'listing_type' === $element ) {
					$value = $listing->get_ad_type();
				} elseif ( 'excerpt' === $element ) {
					// Excerpt is always a plain textarea, so decode entities for editing.
					$value = self::decodeHtmlEntitiesForEdit( $listing->get_listing()->post_excerpt );
				} elseif ( 'category' === $element ) {
					$listingCategories = wp_get_object_terms( $listing_id, rtcl()->category );
					if ( !empty( $field['multiple'] ) ) {
						$value = $listingCategories;
					} else {
						$categories = [];
						if ( !empty( $listingCategories ) ) {
							foreach ( $listingCategories as $term ) {
								$_ancestors = [];
								$_terms = [];
								$childTerm = $term;
								while ( !empty( $term->parent ) && !in_array( $term->parent, $_ancestors, true ) ) {
									$parentTerm = get_term( $term->parent, rtcl()->category );
									if ( !is_wp_error( $parentTerm ) ) {
										$_ancestors[] = $term->parent;
										$_terms[] = $parentTerm;
										$term = $parentTerm;
									}
								}
								$_terms = array_merge( array_reverse( $_terms ), [ $childTerm ] );
								$categories = count( $_terms ) >= count( $categories ) ? $_terms : $categories;
							}
						}
						$value = $categories;
					}
				} elseif ( 'tag' === $element ) {
					$tags = wp_get_object_terms( $listing_id, rtcl()->tag );
					if ( !is_wp_error( $tags ) ) {
						$value = $tags;
					} else {
						$value = [];
					}
				} elseif ( 'location' === $element ) {
					$listingLocations = wp_get_object_terms( $listing_id, rtcl()->location );
					$locations = [];
					if ( !empty( $listingLocations ) ) {
						foreach ( $listingLocations as $location ) {
							$_ancestors = [];
							$_terms = [];
							$childTerm = $location;
							while ( !empty( $location->parent ) && !in_array( $location->parent, $_ancestors, true ) ) {
								$parentTerm = get_term( $location->parent, rtcl()->location );
								if ( !is_wp_error( $parentTerm ) ) {
									$_ancestors[] = $location->parent;
									$_terms[] = $parentTerm;
									$location = $parentTerm;
								}
							}
							$_terms = array_merge( array_reverse( $_terms ), [ $childTerm ] );
							$locations = count( $_terms ) >= count( $locations ) ? $_terms : $locations;
						}
					}

					$value = $locations;
				} elseif ( 'zipcode' === $element ) {
					$value = get_post_meta( $listing_id, 'zipcode', true );
				} elseif ( 'view_count' === $element ) {
					$value = $listing->get_view_counts();
				} elseif ( 'address' === $element ) {
					$value = get_post_meta( $listing_id, 'address', true );
				} elseif ( 'geo_location' === $element ) {
					$value = get_post_meta( $listing_id, '_rtcl_geo_address', true );
				} elseif ( 'phone' === $element ) {
					$value = get_post_meta( $listing_id, 'phone', true );
				} elseif ( 'whatsapp' === $element ) {
					$value = get_post_meta( $listing_id, '_rtcl_whatsapp_number', true );
				} elseif ( 'telegram' === $element ) {
					$value = get_post_meta( $listing_id, '_rtcl_telegram', true );
				} elseif ( 'email' === $element ) {
					$value = $listing->get_email();
				} elseif ( 'website' === $element ) {
					$value = get_post_meta( $listing_id, 'website', true );
				} elseif ( 'social_profiles' === $element ) {
					$value = get_post_meta( $listing_id, '_rtcl_social_profiles', true );
				} elseif ( 'video_urls' === $element ) {
					$value = get_post_meta( $listing_id, '_rtcl_video_urls', true );
				} elseif ( 'pricing' === $element ) {
					$pricing = [];
					if ( !empty( $field['options'] ) && in_array( 'pricing_type', $field['options'] ) ) {
						$pricing['pricing_type'] = $listing->get_pricing_type();
						if ( 'range' === $pricing['pricing_type'] ) {
							$pricing['max_price'] = $listing->get_max_price();
						}
					}

					if ( !empty( $field['options'] ) && in_array( 'price_type', $field['options'] ) ) {
						$pricing['price_type'] = $listing->get_price_type();
					}
					$pricing['price'] = $listing->get_price();
					$pricing['price_unit'] = $listing->get_price_unit();
					$value = $pricing;
				} elseif ( 'map' === $element ) {
					$value = [
						'latitude'  => get_post_meta( $listing_id, 'latitude', true ),
						'longitude' => get_post_meta( $listing_id, 'longitude', true ),
						'hide_map'  => !empty( get_post_meta( $listing_id, 'hide_map', true ) ) ? 1 : '',
					];
				} elseif ( 'business_hours' === $element ) {
					$rawBsh = get_post_meta( $listing_id, '_rtcl_bhs', true );
					$bhs = null;
					if ( $listing->get_form_id() ) {
						if ( !empty( $rawBsh['active'] ) ) {
							$timeFormat = !empty( $field['time_format'] ) ? $field['time_format'] : 'H:i';
							$bhs = [
								'active' => true,
								'type'   => !empty( $rawBsh['type'] ) && 'selective' === $rawBsh['type'] ? 'selective' : 247,
								// 'timezone' => ! empty( $rawBsh['timezone'] ) ? $rawBsh['timezone'] : ''
							];
							if ( 'selective' === $bhs['type'] && !empty( $rawBsh['days'] ) ) {
								foreach ( $rawBsh['days'] as $day_key => $day ) {
									if ( !empty( $day['open'] ) ) {
										$bhs['days'][$day_key]['open'] = true;
										if ( !empty( $day['times'] ) && is_array( $day['times'] ) ) {
											$newTimes = [];
											foreach ( $day['times'] as $time ) {
												if ( !empty( $time['start'] ) && !empty( $time['end'] ) ) {
													$start = Utility::formatTime( $time['start'], $timeFormat, 'H:i' );
													$end = Utility::formatTime( $time['end'], $timeFormat, 'H:i' );
													if ( $start && $end ) {
														$newTimes[] = [
															'start' => $start,
															'end'   => $end
														];
													}
												}
											}
											if ( !empty( $newTimes ) ) {
												$bhs['days'][$day_key]['times'] = $newTimes;
											}
										}
									}
								}
							}
							if ( !empty( $rawBsh['special'] ) && is_array( $rawBsh['special'] ) ) {
								$tempDateList = [];
								$newSBhs = [];
								foreach ( $rawBsh['special'] as $sbh ) {
									if ( !empty( $sbh['date'] ) && !isset( $tempDateList[$sbh['date']] )
										&& $dateObj = Utility::sanitizedDateObj( $sbh['date'] )
									) {
										$date = $dateObj->format( 'Y-m-d' );
										$tempDateList[$date] = $date;
										$newSbh = [
											'date'  => $date,
											'occur' => !empty( $sbh['occur'] ) && $sbh['occur'] === 'once' ? 'once' : 'repeat'
										];
										if ( !empty( $sbh['open'] ) ) {
											$newSbh['open'] = true;
											if ( !empty( $sbh['times'] ) && is_array( $sbh['times'] ) ) {
												$newTimes = [];
												foreach ( $sbh['times'] as $time ) {
													if ( !empty( $time['start'] ) && !empty( $time['end'] ) ) {
														$start = Utility::formatTime( $time['start'], $timeFormat, 'H:i' );
														$end = Utility::formatTime( $time['end'], $timeFormat, 'H:i' );
														if ( $start && $end ) {
															$newTimes[] = [
																'start' => $start,
																'end'   => $end
															];
														}
													}
												}
												if ( !empty( $newTimes ) ) {
													$newSbh['times'] = $newTimes;
												}
											}
										} else {
											$newSbh['open'] = false;
										}
										$newSBhs[] = $newSbh;
									}
								}
								$bhs['special'] = !empty( $newSBhs ) ? $newSBhs : '';
							}
						}
					} else {
						$business_hours = !empty( $rawBsh ) && is_array( $rawBsh ) ? $rawBsh : [];
						$special_bhs = get_post_meta( $listing_id, '_rtcl_special_bhs', true );
						if ( is_array( $special_bhs ) && !empty( $special_bhs ) ) {
							$current_week_day = absint( gmdate( 'w', current_time( 'timestamp' ) ) );
							$special_data = [];
							foreach ( $special_bhs as $special_bh ) {
								if ( !empty( $special_bh['date'] ) ) {
									$week_day = gmdate( 'w', strtotime( $special_bh['date'] ) );
									if ( $week_day !== false && absint( $week_day ) === $current_week_day ) {
										if ( isset( $special_bh['open'] ) ) {
											$special_data['open'] = !empty( $special_bh['open'] );
											if ( !empty( $special_bh['times'] ) && is_array( $special_bh['times'] ) ) {
												$special_data['times'] = $special_bh['times'];
											}
										}
									}
								}
							}
							if ( !empty( $special_data ) ) {
								$business_hours[$current_week_day] = $special_data;
							}
						}
						if ( !empty( $business_hours ) ) {
							$bhs = [
								'active' => true,
								'type'   => 'selective',
								'days'   => $business_hours
							];
						}
					}
					$value = $bhs;
				} elseif ( 'terms_and_condition' === $element ) {
					$value = get_post_meta( $listing_id, 'rtcl_agree', true );
				} elseif ( 'images' === $element ) {
					$attachments = get_children( [
						'post_parent'    => $listing_id,
						'post_type'      => 'attachment',
						'posts_per_page' => -1,
						'post_status'    => 'inherit',
						'orderby'        => 'menu_order',
						'order'          => 'ASC',
						'meta_query'     => [ // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
											  'relation' => 'OR',
											  [
												  'key'     => '_rtcl_attachment_type',
												  'value'   => 'image',
												  'compare' => '='
											  ],
											  [
												  'key'     => '_rtcl_attachment_type',
												  'compare' => 'NOT EXISTS'
											  ]
						]
					] );
					// Old image sorting
					// $attachments = Functions::sort_images( $attachments, $listing_id );
					$images = [];
					if ( !empty( $attachments ) ) {
						$featured_id = intval( get_post_meta( $listing_id, '_thumbnail_id', true ) );
						foreach ( $attachments as $attachment ) {
							$images[] = [
								'uid'       => $attachment->ID,
								'status'    => 'done',
								'url'       => wp_get_attachment_url( $attachment->ID ),
								'featured'  => $featured_id === $attachment->ID,
								'name'      => basename( $attachment->guid ),
								'mime_type' => $attachment->post_mime_type
							];
						}
					}
					$value = $images;
				} elseif ( 'classima_spec_info' === $name ) {
					$feature = get_post_meta( $listing_id, $name, true );
					if ( is_array( $feature ) && !empty( $feature['specs'] ) ) {
						$value = implode( PHP_EOL, array_filter(
							array_map( 'trim', preg_split( '/\r\n|\r|\n/', $feature['specs'] ) )
						) );
					} else {
						$value = $feature;
					}
				} else {
					if ( empty( $field['multiple'] ) ) {
						$value = get_post_meta( $listing_id, $name, true );
					} else {
						$value = get_post_meta( $listing_id, $name );
					}
				}
			} else {
				if ( 'checkbox' === $element ) {
					$value = get_post_meta( $listing_id, $name );
				} elseif ( 'file' === $element ) {
					$value = self::getFieldAttachmentFiles( $listing_id, $field );
				} elseif ( 'date' === $element ) {
					$dateType = !empty( $field['date_type'] ) ? $field['date_type'] : 'single';
					$dateFormat = !empty( $field['date_format'] ) ? $field['date_format'] : 'Y-d-m H:i';
					if ( 'range' === $dateType ) {
						$value = [
							'start' => get_post_meta( $listing_id, $name . '_' . 'start', true ),
							'end'   => get_post_meta( $listing_id, $name . '_' . 'end', true )
						];

						$value['start'] = !empty( $value['start'] ) ? gmdate( $dateFormat, strtotime( $value['start'] ) ) : null;
						$value['end'] = !empty( $value['end'] ) ? gmdate( $dateFormat, strtotime( $value['end'] ) ) : null;
					} else {
						$value = get_post_meta( $listing_id, $name, true );
						$value = !empty( $value ) ? gmdate( $dateFormat, strtotime( $value ) ) : '';
					}
				} elseif ( 'repeater' === $element ) {
					$tempValues = get_post_meta( $listing_id, $name, true );
					if ( !empty( $field['fields'] ) && !empty( $tempValues ) && is_array( $tempValues ) ) {
						$values = [];
						foreach ( $tempValues as $rIndex => $tempValueArray ) {
							if ( !empty( $tempValueArray ) && is_array( $tempValueArray ) ) {
								foreach ( $field['fields'] as $rField ) {
									if ( !empty( $tempValueArray[$rField['name']] ) ) {
										if ( !empty( $rField['element'] ) && 'file' === $rField['element'] ) {
											$values[$rIndex][$rField['name']] = self::getFieldAttachmentFiles( $listing_id, $rField,
												$tempValueArray[$rField['name']], $field );
										} else {
											$values[$rIndex][$rField['name']] = $tempValueArray[$rField['name']];
										}
									}
								}
							}
						}
						$value = !empty( $values ) ? $values : [];
					}
				} else {
					if ( empty( $field['multiple'] ) ) {
						$value = get_post_meta( $listing_id, $name, true );
					} else {
						$value = get_post_meta( $listing_id, $name );
					}
				}
			}

			$formData[$name] = apply_filters( 'rtcl_fb_field_value_' . $element, $value, $field, $listing );
			// Prefill the Website "Link options" only when the listing has a saved choice, so untouched listings keep the defaults.
			if ( 'website' === $element && is_array( get_post_meta( $listing_id, '_rtcl_website_link_options', true ) ) ) {
				$formData['website_link_options'] = Functions::get_listing_website_link_options( $listing, (string) $value );
			}
			$savedUrlLinkOptions = 'url' === $element ? get_post_meta( $listing_id, '_rtcl_url_link_options', true ) : null;
			if ( is_array( $savedUrlLinkOptions ) && ! empty( $savedUrlLinkOptions[ $fieldUuid ] ) ) {
				$formData['url_link_options'][ $fieldUuid ] = ( new FBField( $field ) )->getLinkOptions( $listing_id );
			}
		}

		return apply_filters( 'rtcl_fb_form_data', $formData, $form, $listing );
	}


	/**
	 * Get default form
	 *
	 * @return Model| Form | null
	 */
	public static function getDefaultForm() {
		$form = Form::query()->where( 'default', 1 )->one();

		$form = apply_filters( 'rtcl_fb_form', $form );
		if ( is_a( $form, Form::class ) ) {
			return $form;
		}

		return null;
	}

	public static function getFormList() {
		$forms = [];

		if ( ! self::isEnabled() ) {
			return $forms;
		}

		$allForms = Form::query()->select( 'id,title,`default`' )->where( 'status', 'publish' )->order_by( 'created_at', 'DESC' )->get();

		if ( ! empty( $allForms ) ) {
			foreach ( $allForms as $form ) {
				$forms[ $form->id ] = $form->title;
			}
		}

		return is_array( $forms ) ? $forms : [];
	}

	/**
	 * @param Form $form
	 *
	 * @return null|array
	 */
	public static function getFormDefaultData( $form ) {

		if ( !is_a( $form, Form::class ) || empty( $fields = $form->fields ) ) {
			return null;
		}

		$formData = [];
		foreach ( $fields as $fieldUuid => $field ) {
			if ( empty( $field ) || empty( $field['name'] ) ) {
				continue;
			}
			$name = $field['name'];
			$value = null;

			if ( !empty( $field['default_value'] ) ) {
				$value = apply_filters( 'rtcl/fb/parse_default_value', $field['default_value'], $field, $form );
				if ( $value ) {
					$formData[$name] = $value;
				}
			}
		}

		return apply_filters( 'rtcl/fb/default_data', $formData, $form );
	}

	/**
	 * @param $formData
	 * @param $logics
	 * @param $fields
	 *
	 * @return bool
	 */
	public static function isValidateCondition( $formData, $logics, $fields ) {
		if ( !empty( $logics['relation'] ) && 'and' === strtolower( $logics['relation'] ) ) {
			if ( !empty( $logics['conditions'] ) ) {
				foreach ( $logics['conditions'] as $condition ) {
					if ( !self::checkCondition( $formData, $condition, $fields ) ) {
						return false;
					}
				}

				return true;
			}
		} else {
			if ( !empty( $logics['conditions'] ) ) {
				foreach ( $logics['conditions'] as $condition ) {
					if ( self::checkCondition( $formData, $condition, $fields ) ) {
						return true;
					}
				}
			}
		}

		return false;
	}

	/**
	 * @param array $formData
	 * @param array $condition
	 * @param array $fields
	 *
	 * @return bool
	 */
	public static function checkCondition( $formData, $condition, $fields ) {
		$field = !empty( $condition['fieldId'] ) && !empty( $fields[$condition['fieldId']] ) ? $fields[$condition['fieldId']] : '';
		if ( empty( $field ) ) {
			return false;
		}
		// Fixed: missing key at array element
		$condition = wp_parse_args( $condition, ['fieldId'=> '', 'value'=> '', 'operator' => '']);
		$fieldName = $field['name'];
		$currentValue = $formData[$fieldName] ?? null;
		if ( '=' === $condition['operator'] ) {
			return $currentValue == $condition['value'];
		} elseif ( '!=' === $condition['operator'] ) {
			return $currentValue != $condition['value'];
		} elseif ( 'contains' === $condition['operator'] ) {
			return is_array( $currentValue ) && in_array( $condition['value'], $currentValue );
		} elseif ( 'doNotContains' === $condition['operator'] ) {
			return !is_array( $currentValue ) || !in_array( $condition['value'], $currentValue );
		} elseif ( 'startsWith' === $condition['operator'] ) {
			return $currentValue && str_starts_with( $currentValue, $condition['value'] );
		} elseif ( 'endsWith' === $condition['operator'] ) {
			return $currentValue && str_ends_with( $currentValue, $condition['value'] );
		} elseif ( 'empty' === $condition['operator'] ) {
			return $currentValue === null || $currentValue === '';
		} elseif ( 'notEmpty' === $condition['operator'] ) {
			return $currentValue !== null && $currentValue !== '';
		}

		return false;
	}

	/**
	 * Get plain text length for a field value.
	 * For wp_editor fields (description, textarea with editor_type wp_editor, excerpt),
	 * strips HTML tags before counting to match frontend character counting behavior.
	 *
	 * @param string $value
	 * @param array  $field
	 *
	 * @return int
	 */
	public static function getFieldTextLength( $value, array $field ): int {
		if ( ! is_string( $value ) || '' === $value ) {
			return 0;
		}
		$isWpEditor = false;
		if ( in_array( $field['element'] ?? '', [ 'description', 'excerpt' ], true ) ) {
			$isWpEditor = true;
		} elseif ( ( $field['element'] ?? '' ) === 'textarea' && ! empty( $field['editor_type'] ) && 'wp_editor' === $field['editor_type'] ) {
			$isWpEditor = true;
		}
		if ( $isWpEditor ) {
			return mb_strlen( wp_strip_all_tags( $value ) );
		}

		return mb_strlen( $value );
	}

	/**
	 * Collapse every run of consecutive spaces into a single space.
	 *
	 * Collapses runs of 2+ real spaces/tabs, U+00A0, and the &nbsp; entities the
	 * WP editor inserts; line breaks are preserved. This is the aggressive form
	 * used only when a field opts in via its "remove_extra_spaces" setting, so
	 * the default (setting off / absent) leaves all content untouched - existing
	 * listings and forms are unaffected. Mirrors the frontend collapseExtraSpaces().
	 *
	 * @param string $value
	 *
	 * @return string
	 */
	public static function collapseExtraSpaces( $value ): string {
		if ( ! is_string( $value ) || '' === $value ) {
			return is_string( $value ) ? $value : '';
		}
		// Collapse every run of consecutive spaces - real spaces/tabs, U+00A0, and the
		// &nbsp; / &#160; / &#xA0; entities the WP editor inserts - into one space.
		$normalized = preg_replace( '/(?:&nbsp;|&#0*160;|&#x0*a0;|[^\S\r\n]|\x{00A0}){2,}/iu', ' ', $value );

		return null === $normalized ? $value : $normalized;
	}

	/**
	 * Decode HTML entities so a value renders correctly inside a plain edit field.
	 *
	 * Content saved through wp_kses_post() is stored with entities (& becomes
	 * &amp;, spaces the editor kept become &nbsp;, etc.). The front-end renders
	 * those decoded, but a plain textarea / React input shows the raw entity text.
	 * Decoding on load makes the edit form match what the visitor sees. Real HTML
	 * tags are untouched (they are not entities), so WP-editor markup is safe.
	 *
	 * @param string $value
	 *
	 * @return string
	 */
	public static function decodeHtmlEntitiesForEdit( $value ) {
		if ( ! is_string( $value ) || '' === $value ) {
			return $value;
		}

		return html_entity_decode( $value, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	}

	/**
	 * Check whether a URL belongs to a given social platform.
	 *
	 * Accepts the URL when its host equals one of the platform's allowed domains
	 * or is a sub-domain of it (so www./m./country sub-domains and official short
	 * links pass). Platforms with no domain restriction defined accept any valid
	 * URL. Mirrors the frontend check in SocialProfiles.jsx.
	 *
	 * @param string $url
	 * @param string $platform
	 *
	 * @return bool
	 */
	public static function social_url_matches_platform( $url, $platform ): bool {
		$domainsMap = Options::get_social_profile_domains();
		$domains    = ! empty( $domainsMap[ $platform ] ) ? (array) $domainsMap[ $platform ] : [];
		if ( empty( $domains ) ) {
			return true; // No restriction configured for this platform.
		}
		$host = wp_parse_url( $url, PHP_URL_HOST );
		if ( ! $host ) {
			return false;
		}
		$host = strtolower( $host );
		if ( str_starts_with( $host, 'www.' ) ) {
			$host = substr( $host, 4 );
		}
		foreach ( $domains as $domain ) {
			$domain = strtolower( ltrim( (string) $domain ) );
			if ( '' === $domain ) {
				continue;
			}
			if ( $host === $domain || str_ends_with( $host, '.' . $domain ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * @param string|array $value
	 * @param array $field
	 * @param Listing | null $listing
	 *
	 * @return array|null
	 */
	public static function isValidateField( $value, array $field, $listing ) {
		// Escape validation is it its from API call and recapture
		if ( wp_is_rest_endpoint() && !empty( $field['element'] ) && "recaptcha" === $field['element'] ) {
			return null;
		}
		$rules = !empty( $field['validation'] ) ? $field['validation'] : [];
		if ( !empty( $rules ) ) {
			$errors = [];

			foreach ( $rules as $ruleKey => $rule ) {
				if ( ( false === $rule['value'] || 'false' === $rule['value'] ) ) {
					continue;
				}
				$hasError = false;
				if ( 'required' === $ruleKey ) {
					if ( 'pricing' === $field['element'] ) {
						if ( !empty( $field['options'] ) && is_array( $field['options'] ) ) {
							$ruleMessage = !empty( $rule['message'] ) ? str_replace( '{value}', $rule['value'], $rule['message'] ) : '';
							$priceRequiredErrors = [];
							if ( in_array( 'pricing_type', $field['options'] ) ) {
								if ( empty( $value['pricing_type'] ) ) {
									$priceRequiredErrors['pricing_type'] = $ruleMessage;
								}
							}
							if ( !in_array( 'pricing_type', $field['options'] )
								|| ( in_array( 'pricing_type', $field['options'] )
									&& !empty( $value['pricing_type'] )
									&& $value['pricing_type'] !== "disabled" )
							) {
								if ( in_array( 'price_type', $field['options'] ) ) {
									if ( empty( $value['price_type'] ) ) {
										$priceRequiredErrors['price_type'] = $ruleMessage;
									}
								}
								if ( ( !in_array( 'price_type', $field['options'] )
									|| ( in_array( 'price_type', $field['options'] )
										&& !empty( $value['price_type'] )
										&& $value['price_type'] !== "on_call" ) )
								) {
									if ( in_array( 'price_unit', $field['options'] ) ) {
										if ( empty( $value['price_unit'] ) ) {
											$priceRequiredErrors['price_unit'] = $ruleMessage;
										}
									}
									if ( empty( $value['price'] ) ) {
										$priceRequiredErrors['price'] = $ruleMessage;
									}
									if ( in_array( 'pricing_type', $field['options'] ) && !empty( $value['pricing_type'] )
										&& $value['pricing_type'] === "range"
									) {
										if ( empty( $value['max_price'] ) ) {
											$priceRequiredErrors['max_price'] = $ruleMessage;
										}
									}
								}
							}
							if ( !empty( $priceRequiredErrors ) ) {
								$errors[$ruleKey] = $priceRequiredErrors;
							}
						} else {
							$hasError = empty( $value['price'] );
						}
					} else {
						$hasError = !$value;
					}
				} elseif ( 'min' === $ruleKey ) {
					if ( "number" === $field['element'] ) {
						if ( $rule['value'] ) {
							if ( $value && $value < $rule['value'] ) {
								$hasError = true;
							}
						}
					} else {
						if ( $rule['value'] ) {
							$checkLength = self::getFieldTextLength( $value, $field );
							if ( $value && ( $checkLength < $rule['value'] ) ) {
								$hasError = true;
							}
						}
					}
				} elseif ( 'max' === $ruleKey ) {
					$ruleValue = Functions::convertToNumber( $rule['value'] );
					if ( $ruleValue !== null ) {
						if ( "number" === $field['element'] ) {
							if ( $value && $value > $ruleValue ) {
								$hasError = true;
							}
						} else {
							$checkLength = self::getFieldTextLength( $value, $field );
							if ( $ruleValue && $value && $checkLength > $ruleValue ) {
								$hasError = true;
							}
						}
					}

				} elseif ( 'email' === $ruleKey ) {
					if ( $value && !is_email( $value ) ) {
						$hasError = true;
					}
				} elseif ( 'url' === $ruleKey ) {
					if ( $value && !filter_var( $value, FILTER_VALIDATE_URL ) ) {
						$hasError = true;
					}
				} elseif ( 'regex' === $ruleKey ) {
					if ( $value && !empty( $rule['value'] ) ) {
						$pattern = '/' . addcslashes( $rule['value'], '/' ) . '/u';
						if ( @preg_match( $pattern, '' ) !== false && !preg_match( $pattern, $value ) ) {
							$hasError = true;
						}
					}
				}

				if ( true === $hasError && $rule['message'] ) {
					$errors[$ruleKey] = str_replace( '{value}', $rule['value'], $rule['message'] );
				}
			}
			if ( $value ) {
				if ( 'listing_type' === $field['element'] ) {
					if ( !in_array( $value, array_keys( Functions::get_listing_types() ) ) ) {
						$errors['not_exist'] = __( 'Listing type is not exist', 'classified-listing' );
					}
				} elseif ( 'tag' === $field['element'] ) {
					if ( is_array( $value ) ) {
						foreach ( $value as $tag ) {
							$tagId = is_array( $tag ) && isset( $tag['term_id'] ) ? $tag['term_id'] : $tag;
							if ( !term_exists( absint( $tagId ), rtcl()->tag ) ) {
								$errors['not_exist'] = __( 'Tag is not exist', 'classified-listing' );
								break;
							}
						}
					} else {
						if ( !term_exists( absint( $value ), rtcl()->tag ) ) {
							$errors['not_exist'] = __( 'Tag is not exist', 'classified-listing' );
						}
					}
				} elseif ( 'category' === $field['element'] ) {
					if ( is_array( $value ) ) {
						foreach ( $value as $category ) {
							$categoryId = is_array( $category ) && isset( $category['term_id'] ) ? $category['term_id'] : $category;
							if ( !term_exists( absint( $categoryId ), rtcl()->category ) ) {
								$errors['not_exist'] = __( 'Category is not exist', 'classified-listing' );
								break;
							}
						}
					} else {
						if ( !term_exists( absint( $value ), rtcl()->category ) ) {
							$errors['not_exist'] = __( 'Category is not exist', 'classified-listing' );
						}
					}

					if ( !$listing && has_action( 'rtcl_before_add_edit_listing_into_category_condition' ) ) {
						Functions::clear_notices();
						if ( is_array( $value ) ) {
							$category = end( $value );
							$category_id = is_array( $category ) && isset( $category['term_id'] ) ? $category['term_id'] : $category;
						} else {
							$category_id = $value;
						}
						do_action( 'rtcl_before_add_edit_listing_into_category_condition', 0, $category_id );
						if ( Functions::notice_count( 'error' ) ) {
							$errors = Functions::get_notices( 'error' );
							$errors['membership_error'] = $errors[0];
						}
					}
				} elseif ( 'location' === $field['element'] ) {
					if ( is_array( $value ) ) {
						foreach ( $value as $tag ) {
							$tagId = is_array( $tag ) && isset( $tag['term_id'] ) ? $tag['term_id'] : $tag;
							if ( !term_exists( absint( $tagId ), rtcl()->location ) ) {
								$errors['not_exist'] = __( 'Location is not exist', 'classified-listing' );
								break;
							}
						}
					} else {
						if ( !term_exists( absint( $value ), rtcl()->location ) ) {
							$errors['not_exist'] = __( 'Location is not exist', 'classified-listing' );
						}
					}
				} elseif ( 'email' === $field['element'] ) {
					// Only flag here when the `email` validation rule hasn't already caught it,
					// so the field never shows two "invalid email" messages at once.
					if ( empty( $errors['email'] ) && !is_email( $value ) ) {
						$errors['invalid_email'] = __( 'Invalid email', 'classified-listing' );
					}
				} elseif ( 'website' === $field['element'] || 'url' === $field['element'] ) {
					// Only flag here when the `url` validation rule hasn't already caught it,
					// so the field never shows two "invalid url" messages at once.
					if ( empty( $errors['url'] ) && filter_var( $value, FILTER_VALIDATE_URL ) === false ) {
						$errors['invalid_url'] = __( 'Invalid url', 'classified-listing' );
					}
				} elseif ( 'social_profiles' === $field['element'] ) {
					if ( is_array( $value ) ) {
						$socialLabels = Options::get_social_profiles_list();
						foreach ( $value as $spKey => $spUrl ) {
							if ( empty( $spUrl ) ) {
								continue;
							}
							if ( filter_var( $spUrl, FILTER_VALIDATE_URL ) === false ) {
								/* translators: %s: social profile key */
								$errors[ $spKey ] = sprintf( __( 'Invalid URL for %s', 'classified-listing' ), $spKey );
							} elseif ( ! self::social_url_matches_platform( $spUrl, $spKey ) ) {
								$spLabel = $socialLabels[ $spKey ] ?? $spKey;
								/* translators: %s: social platform name, e.g. Facebook */
								$errors[ $spKey ] = sprintf( __( 'Please enter a valid %s URL', 'classified-listing' ), $spLabel );
							}
						}
					}
				} elseif ( 'video_urls' === $field['element'] ) {
					//$pattern = '/(https?:\/\/)(www.)?(youtube.com\/watch[?]v=([a-zA-Z0-9_-]{11}))|https?:\/\/(www.)?vimeo.com\/(\d+)/';
					$pattern = '/^(https?:\/\/)?(www\.)?(youtube\.com\/(watch\?v=|shorts\/)|youtu\.be\/)([a-zA-Z0-9_-]{11})$|^(https?:\/\/)?(www\.)?vimeo\.com\/(\d+)$/';
					if ( is_array( $value ) ) {
						foreach ( $value as $videoUrl ) {
							if ( !preg_match( $pattern, $videoUrl ) ) {
								$errors['invalid_url'] = __( 'Invalid video url', 'classified-listing' );
								break;
							}
						}
					} else {
						if ( !preg_match( $pattern, $value ) ) {
							$errors['invalid_url'] = __( 'Invalid video url', 'classified-listing' );
						}
					}
				} elseif ( 'select' === $field['element'] || 'radio' === $field['element'] ) {
					if ( !empty( $field['options'] ) ) {
						$_selectValid = false;
						foreach ( $field['options'] as $option ) {
							if ( !empty( $option['value'] ) && $option['value'] === $value ) {
								$_selectValid = true;
								break;
							}
						}
						if ( !$_selectValid ) {
							$errors['not_exist'] = __( 'Option not exist', 'classified-listing' );
						}
					}
				} elseif ( 'checkbox' === $field['element'] ) {
					if ( is_array( $value ) ) {
						if ( !empty( $field['options'] ) ) {
							foreach ( $value as $_value ) {
								$_checkboxValid = false;
								foreach ( $field['options'] as $option ) {
									if ( !empty( $option['value'] ) && in_array( $option['value'], $value ) ) {
										$_checkboxValid = true;
										break;
									}
								}
								if ( !$_checkboxValid ) {
									$errors['not_exist'] = __( 'Option not exist', 'classified-listing' );
									break;
								}
							}
						} else {
							$errors['not_exist'] = __( 'Option not exist', 'classified-listing' );
						}
					} else {
						$errors['invalid_value'] = __( 'Value should ne an array', 'classified-listing' );
					}
				} elseif ( 'recaptcha' === $field['element'] ) {
					$recaptchaSecretKey = Functions::get_option_item( 'rtcl_misc_settings', 'recaptcha_secret_key' );
					if ( !$recaptchaSecretKey ) {
						$errors['empty_recaptcha_key'] = __( 'Invalid Google reCAPTACHA secret key', 'classified-listing' );
					}
					$request = wp_remote_get( 'https://www.google.com/recaptcha/api/siteverify?secret=' . $recaptchaSecretKey . '&response=' . $value
						. '&remoteip=' . $_SERVER['REMOTE_ADDR'] );
					$response_body = wp_remote_retrieve_body( $request );
					$response = json_decode( $response_body );
					if ( empty( $response->success ) || true !== $response->success ) {
						$errors['invalid_recaptcha'] = __( 'Error in Google reCAPTACHA', 'classified-listing' );
					}
				}
			}
			if ( !empty( $errors ) ) {
				return $errors;
			}
		}

		return null;
	}


	/**
	 * @param array $values
	 * @param array $field
	 * @param Listing | null $listing
	 *
	 * @return array|null
	 */
	public static function isValidateRepeaterField( $values, array $field, $listing ) {
		if ( !empty( $field['fields'] ) && is_array( $field['fields'] ) && is_array( $values ) && !empty( $values ) ) {
			$errors = [];
			foreach ( $values as $_repeaterIndex => $_repeaterValue ) {
				$itemErrors = [];
				foreach ( $field['fields'] as $_repeaterFieldIndex => $_repeaterField ) {
					if ( empty( $_repeaterField['name'] ) ) {
						continue;
					}
					$_e = self::isValidateField( $_repeaterValue[$_repeaterField['name']] ?? '', $field, $listing );
					if ( $_e ) {
						$itemErrors[$_repeaterField['name']] = $_e;
					}
				}
				if ( !empty( $itemErrors ) ) {
					$errors[$_repeaterIndex] = $itemErrors;
				}
			}

			if ( !empty( $errors ) ) {
				return $errors;
			}
		}

		return null;
	}

	/**
	 * @param array $rawFormData
	 * @param Form | Model $form
	 * @param Listing | null $listing
	 * @param array $args {
	 *     Optional.
	 *
	 *     @type bool $is_admin_end    Whether the form is submitted from the admin listing editor.
	 *     @type bool $skip_admin_only Skip admin-only fields: the caller does not save them for this user.
	 * }
	 *
	 * @return array
	 */
	public static function formDataValidation( $rawFormData, $form, $listing, $args = [] ) {
		$isAdminEnd    = ! empty( $args['is_admin_end'] );
		$skipAdminOnly = ! empty( $args['skip_admin_only'] );
		$errors = [];
		$sections = $form->sections;
		$fields = $form->fields;
		$availableFields = AvailableFields::get();
		if ( !empty( $sections ) ) {
			foreach ( $sections as $section ) {
				$logics = $section['logics'];
				if ( !empty( $logics['status'] ) && in_array( $logics['status'], [ true, 'true' ], true ) ) {
					if ( !self::isValidateCondition( $rawFormData, $logics, $fields ) ) {
						continue;
					}
				}

				$columns = is_array( $section['containers'] ) ? $section['containers'] : [];

				foreach ( $columns as $column ) {
					$fieldIds = is_array( $column['fields'] ) ? $column['fields'] : [];
					foreach ( $fieldIds as $fieldId ) {
						$field = !empty( $fields[$fieldId] ) ? $fields[$fieldId] : '';
						if ( empty( $field ) || empty( $availableFields[$field['element']] ) ) {
							continue;
						}
						if ( $skipAdminOnly && self::isAdminOnlyField( $field ) ) {
							continue;
						}
						$uuid = $field['uuid'];
						$name = !empty( $field['name'] ) ? $field['name'] : null;
						// Validate unless the field's conditional logic is enabled AND its condition fails
						// (i.e. the field is hidden). When logic is off, always validate.
						$logicsEnabled = in_array( $field['logics']['status'] ?? null, [ true, 'true' ], true );
						if ( !$logicsEnabled || self::isValidateCondition( $rawFormData, $field['logics'], $fields ) ) {

							if ( $field['element'] === 'repeater' ) {
								$_errors = self::isValidateRepeaterField( $rawFormData[$name] ?? '', $field, $listing );
							} elseif ( isset( $rawFormData[$name] ) ) {
								$_errors = self::isValidateField( $rawFormData[$name], $field, $listing );
							} elseif ( self::isValidatedWhenOmitted( $field, $isAdminEnd ) ) {
								// A field left out of the request is saved as empty, so it must pass "required" as empty.
								$_errors = self::isValidateField( '', $field, $listing );
							} else {
								$_errors = null;
							}

							if ( $_errors ) {
								$errors[$uuid] = $_errors;
							}
						}
					}
				}
			}
		}

		return $errors;
	}

	/**
	 * Whether a visible field that is missing from the submitted form data must still be validated (as empty).
	 *
	 * The listing save writes an empty value for these elements when their key is absent, so skipping
	 * validation would let a request that simply omits a required field erase its stored value.
	 * Elements that are saved through other requests (images, files) or that keep their stored
	 * value when absent (category, location, pricing, map…) are not listed.
	 *
	 * @param array $field      Form field.
	 * @param bool  $isAdminEnd Whether the form is submitted from the admin listing editor.
	 *
	 * @return bool
	 */
	public static function isValidatedWhenOmitted( array $field, bool $isAdminEnd = false ): bool {
		$element = $field['element'] ?? '';

		// Admin-only fields are not rendered for listing owners, so owners never send them.
		if ( ! $isAdminEnd && self::isAdminOnlyField( $field ) ) {
			return false;
		}

		// In the admin editor, title and description come from the WordPress editor, not the form data.
		if ( $isAdminEnd && in_array( $element, [ 'title', 'description' ], true ) ) {
			return false;
		}

		$elements = apply_filters( 'rtcl_fb_validate_omitted_field_elements', [
			'title',
			'description',
			'excerpt',
			'listing_type',
			'zipcode',
			'address',
			'phone',
			'whatsapp',
			'telegram',
			'email',
			'website',
			'text',
			'textarea',
			'number',
			'select',
			'radio',
			'checkbox',
			'date',
			'url',
			'color_picker',
		], $field, $isAdminEnd );

		return is_array( $elements ) && in_array( $element, $elements, true );
	}

	/**
	 * Whether a form field is marked "admin use only".
	 *
	 * @param array $field Form field.
	 *
	 * @return bool
	 */
	public static function isAdminOnlyField( array $field ): bool {
		return in_array( $field['admin_use_only'] ?? false, [ true, 'true', 1, '1' ], true );
	}

	/**
	 * Whether the current user may use the admin listing editor's powers: switch the form, change
	 * the category or listing type after posting, and fill admin-only fields.
	 *
	 * @param int $listing_id Listing ID, 0 for a new listing.
	 *
	 * @return bool
	 */
	public static function currentUserCanAdminEditListing( int $listing_id = 0 ): bool {
		$can = current_user_can( 'edit_others_' . rtcl()->post_type . 's' );

		return (bool) apply_filters( 'rtcl_fb_current_user_can_admin_edit_listing', $can, $listing_id );
	}

	/**
	 * Update a single-value listing meta and report whether the value is stored.
	 *
	 * update_post_meta() also returns false when the stored value is already identical, so a false
	 * result only counts as a failure when the stored value differs from the requested one.
	 *
	 * @param int    $listing_id Listing ID.
	 * @param string $meta_key   Meta key.
	 * @param mixed  $meta_value Meta value (slashed, like update_post_meta() expects).
	 *
	 * @return bool True when the value is stored.
	 */
	public static function updateListingMeta( int $listing_id, string $meta_key, $meta_value ): bool {
		if ( false !== update_post_meta( $listing_id, $meta_key, $meta_value ) ) {
			return true;
		}

		// Compare the way the database stores it: an UPDATE that changes no row also returns false.
		$expected = maybe_serialize( sanitize_meta( $meta_key, wp_unslash( $meta_value ), 'post', get_post_type( $listing_id ) ) );
		$stored   = get_post_meta( $listing_id, $meta_key, false );
		if ( empty( $stored ) || ! is_array( $stored ) ) {
			return false;
		}
		foreach ( $stored as $storedValue ) {
			if ( (string) maybe_serialize( $storedValue ) !== (string) $expected ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Delete a listing meta and report whether it is gone.
	 *
	 * @param int    $listing_id Listing ID.
	 * @param string $meta_key   Meta key.
	 *
	 * @return bool True when no value is stored any more.
	 */
	public static function deleteListingMeta( int $listing_id, string $meta_key ): bool {
		return delete_post_meta( $listing_id, $meta_key ) || ! metadata_exists( 'post', $listing_id, $meta_key );
	}

	/**
	 * Store a multi-value listing meta (one row per value, e.g. checkbox fields) without losing data.
	 *
	 * Unchanged values are left untouched. New values are added before removed ones are deleted,
	 * so a failed write never leaves the field emptier than it was before the update.
	 *
	 * @param int    $listing_id Listing ID.
	 * @param string $meta_key   Meta key.
	 * @param mixed  $values     New values (slashed, like add_post_meta() expects). Empty values are ignored.
	 *
	 * @return bool True when every write succeeded.
	 */
	public static function updateListingMultiMeta( int $listing_id, string $meta_key, $values ): bool {
		$newValues = [];
		foreach ( is_array( $values ) ? $values : [] as $value ) {
			if ( $value && is_scalar( $value ) ) {
				$newValues[] = (string) wp_unslash( $value );
			}
		}
		$newValues = array_values( array_unique( $newValues ) );

		// Keep the stored value itself next to its string form: deleting by value needs the original.
		$oldValues = [];
		foreach ( get_post_meta( $listing_id, $meta_key, false ) as $storedValue ) {
			$oldValues[ is_scalar( $storedValue ) ? (string) $storedValue : maybe_serialize( $storedValue ) ] = $storedValue;
		}

		$toAdd    = array_diff( $newValues, array_map( 'strval', array_keys( $oldValues ) ) );
		$toDelete = array_diff( array_map( 'strval', array_keys( $oldValues ) ), $newValues );

		foreach ( $toAdd as $value ) {
			if ( ! add_post_meta( $listing_id, $meta_key, wp_slash( $value ) ) ) {
				return false; // Stop before deleting anything: the previous values stay in place.
			}
		}

		$success = true;
		foreach ( $toDelete as $key ) {
			if ( ! delete_post_meta( $listing_id, $meta_key, wp_slash( $oldValues[ $key ] ) ) ) {
				$success = false;
			}
		}

		return $success;
	}

	/**
	 * Save the meta data collected from a listing form submission.
	 *
	 * Shared by the listing form AJAX handler and the Pro REST API.
	 *
	 * @param int   $listing_id Listing ID.
	 * @param array $metaData   Items of [ 'name' => meta key, 'value' => slashed value, 'field' => form field (optional) ].
	 * @param array $args {
	 *     Optional.
	 *
	 *     @type bool $skip_ad_type Do not change the listing type (owners cannot change it after posting).
	 * }
	 *
	 * @return string[] Meta keys that could not be saved. Empty when everything was saved.
	 */
	public static function saveListingMetaData( int $listing_id, array $metaData, array $args = [] ): array {
		$skipAdType = ! empty( $args['skip_ad_type'] );
		$failed     = [];

		foreach ( $metaData as $metaItem ) {
			if ( empty( $metaItem['name'] ) ) {
				continue;
			}
			$metaItemName = $metaItem['name'];
			if ( $skipAdType && 'ad_type' === $metaItemName ) {
				continue;
			}
			$metaItemValue = $metaItem['value'] ?? null;
			$element       = ! empty( $metaItem['field']['element'] ) ? $metaItem['field']['element'] : '';

			if ( 'date' === $element && is_array( $metaItemValue ) && ! empty( $metaItemValue ) ) {
				foreach ( $metaItemValue as $key => $v ) {
					if ( ! self::updateListingMeta( $listing_id, $metaItemName . '_' . $key, $v ) ) {
						$failed[] = $metaItemName . '_' . $key;
					}
				}
				continue;
			}

			if ( 'date' === $element ) {
				$saved = self::updateListingMeta( $listing_id, $metaItemName, $metaItemValue );
			} elseif ( 'checkbox' === $element ) {
				$saved = self::updateListingMultiMeta( $listing_id, $metaItemName, $metaItemValue );
			} elseif ( 'social_profiles' === $element ) {
				$saved = ! empty( $metaItemValue )
					? self::updateListingMeta( $listing_id, '_rtcl_social_profiles', $metaItemValue )
					: self::deleteListingMeta( $listing_id, '_rtcl_social_profiles' );
			} elseif ( $element && null === $metaItemValue ) {
				$saved = self::deleteListingMeta( $listing_id, $metaItemName );
			} else {
				$saved = self::updateListingMeta( $listing_id, $metaItemName, $metaItemValue );
			}

			if ( ! $saved ) {
				$failed[] = $metaItemName;
			}
		}

		return $failed;
	}

	/**
	 * Parse a date string in the given PHP format, tolerating localized month/weekday names.
	 *
	 * Date pickers use WordPress' moment.js, which core localizes to the site language, so a
	 * value like "12 ноября, 2025" can arrive while PHP only parses English names.
	 *
	 * @param string $format PHP date format.
	 * @param string $value  Date string.
	 *
	 * @return DateTime|false
	 */
	public static function createDateFromFormat( $format, $value ) {
		if ( ! is_string( $value ) || '' === $value ) {
			return false;
		}

		$date = DateTime::createFromFormat( $format, $value );
		if ( $date ) {
			return $date;
		}

		global $wp_locale;
		if ( empty( $wp_locale ) || ! is_object( $wp_locale ) ) {
			return false;
		}

		$map = [];
		for ( $m = 1; $m <= 12; $m ++ ) {
			$key       = zeroise( $m, 2 );
			$timestamp = gmmktime( 0, 0, 0, $m, 1, 2000 );
			$full      = gmdate( 'F', $timestamp );
			if ( ! empty( $wp_locale->month[ $key ] ) ) {
				$map[ $wp_locale->month[ $key ] ] = $full;
				if ( ! empty( $wp_locale->month_abbrev[ $wp_locale->month[ $key ] ] ) ) {
					$map[ $wp_locale->month_abbrev[ $wp_locale->month[ $key ] ] ] = gmdate( 'M', $timestamp );
				}
			}
			if ( ! empty( $wp_locale->month_genitive[ $key ] ) ) {
				$map[ $wp_locale->month_genitive[ $key ] ] = $full;
			}
		}
		for ( $d = 0; $d <= 6; $d ++ ) {
			$timestamp = gmmktime( 0, 0, 0, 1, 2 + $d, 2000 ); // 2 Jan 2000 was a Sunday.
			if ( ! empty( $wp_locale->weekday[ $d ] ) ) {
				$map[ $wp_locale->weekday[ $d ] ] = gmdate( 'l', $timestamp );
				if ( ! empty( $wp_locale->weekday_abbrev[ $wp_locale->weekday[ $d ] ] ) ) {
					$map[ $wp_locale->weekday_abbrev[ $wp_locale->weekday[ $d ] ] ] = gmdate( 'D', $timestamp );
				}
			}
		}

		$delocalized = strtr( $value, $map );
		if ( $delocalized === $value ) {
			return false;
		}

		return DateTime::createFromFormat( $format, $delocalized );
	}

	/**
	 * @param              $rawValue
	 * @param              $field
	 * @param Listing|null $listing
	 *
	 * @return mixed|null
	 */
	public static function sanitizeFieldValue( $rawValue, $field, $listing = null ) {
		if ( null == $rawValue || '' == $rawValue ) {
			return $rawValue;
		}
		$element = !empty( $field['element'] ) ? $field['element'] : null;

		switch ( $element ) {
			case 'title':
				$sanitize_value = sanitize_text_field( $rawValue );
				if ( $sanitize_value && !current_user_can( 'administrator' ) && !current_user_can( 'editor' ) ) {
					$sanitize_value = strip_shortcodes( $sanitize_value );
				}

				if ( !empty( $field['validation']['max']['value'] ) && $title_limit = absint( $field['validation']['max']['value'] ) ) {
					if ( strlen( $sanitize_value ) > $title_limit ) {
						$sanitize_value = mb_substr( $sanitize_value, 0, $title_limit, 'utf-8' );
					}
				}
				break;
			case 'description':
			case 'excerpt':
				if ( !current_user_can( 'administrator' ) && !current_user_can( 'editor' ) ) {
					$rawValue = strip_shortcodes( $rawValue );
				}
				if ( !empty( $field['validation']['max']['value'] ) && $description_limit = absint( $field['validation']['max']['value'] ) ) {
					if ( mb_strlen( wp_strip_all_tags( $rawValue ) ) > $description_limit ) {
						$sanitize_value = wp_filter_nohtml_kses( $rawValue );
						$sanitize_value = mb_substr( $sanitize_value, 0, $description_limit, 'utf-8' );
					} else {
						$sanitize_value = wp_kses_post( $rawValue );
					}
				} else {
					$sanitize_value = wp_kses_post( $rawValue );
				}
				// Keep visitors' markup from posing as plugin elements (sliders, maps, date pickers).
				$sanitize_value = Functions::sanitize_user_html( $sanitize_value );
				// Only collapse extra spaces when the field opts in (default: keep as-is).
				if ( ! empty( $field['remove_extra_spaces'] ) ) {
					$sanitize_value = self::collapseExtraSpaces( $sanitize_value );
				}

				break;
			case 'textarea':
				if ( !empty( $field['editor_type'] ) && 'wp_editor' === $field['editor_type'] ) {
					$sanitize_value = Functions::sanitize_user_html( wp_kses_post( wp_unslash( $rawValue ) ) );
				} else {
					$sanitize_value = sanitize_textarea_field( wp_unslash( $rawValue ) );
				}
				if ( ! empty( $field['remove_extra_spaces'] ) ) {
					$sanitize_value = self::collapseExtraSpaces( $sanitize_value );
				}
				break;
			case 'address':
				$sanitize_value = sanitize_textarea_field( wp_unslash( $rawValue ) );
				break;
			case 'html':
				$sanitize_value = Functions::sanitize_user_html( wp_kses_post( $rawValue ) );
				break;
			case 'checkbox':
				$sanitize_value = array_map( 'esc_attr', is_array( $rawValue ) ? $rawValue : [] );
				break;
			case 'view_count':
				$sanitize_value = absint( $rawValue );
				break;
			case 'website':
			case 'url':
				$sanitize_value = esc_url_raw( $rawValue );
				break;
			case 'social_profiles':
				$sanitize_value = [];
				if ( is_array( $rawValue ) ) {
					$socialProfilesList = array_keys( Options::get_social_profiles_list() );
					foreach ( $rawValue as $spKey => $spValue ) {
						if ( in_array( $spKey, $socialProfilesList ) ) {
							$sanitize_value[$spKey] = esc_url_raw( $spValue );
						}
					}
				}
				break;
			case 'date':
				$dateType = !empty( $field['date_type'] ) ? $field['date_type'] : 'single';
				$dateFormat = !empty( $field['date_format'] ) ? $field['date_format'] : 'Y-m-d';
				$pickerType = strpos( $dateFormat, 'h:i A' ) !== false || strpos( $dateFormat, 'H:i' ) !== false ? 'time' : 'date';
				$raw_date_save_format = Functions::get_custom_field_save_date_format();
				if ( $pickerType === 'time' ) {
					$date_save_format = implode( ' ', $raw_date_save_format );
				} else {
					$date_save_format = $raw_date_save_format['date'];
				}

				try {
					if ( $dateType === 'range' ) {
						$start = $end = '';
						if ( !empty( $rawValue['start'] ) ) {
							$date = self::createDateFromFormat( $dateFormat, $rawValue['start'] );
							$start = $date ? $date->format( $date_save_format ) : '';
						}
						if ( !empty( $rawValue['end'] ) ) {
							$date = self::createDateFromFormat( $dateFormat, $rawValue['end'] );
							$end = $date ? $date->format( $date_save_format ) : '';
						}
						$formatted_date = [
							'start' => $start,
							'end'   => $end
						];
					} else {
						$date = self::createDateFromFormat( $dateFormat, $rawValue );
						$formatted_date = $date ? $date->format( $date_save_format ) : '';
					}
				} catch ( \Exception $e ) {
					$formatted_date = $dateType === 'range' ? [
						'start' => '',
						'end'   => ''
					] : '';
				}

				$sanitize_value = $formatted_date;
				break;
			case 'video_urls':
				$sanitize_value = [];
				if ( !empty( $rawValue ) ) {
					// Pattern to check youtube or vimeo url
					//$pattern = '/(https?:\/\/)(www.)?(youtube.com\/watch[?]v=([a-zA-Z0-9_-]{11}))|https?:\/\/(www.)?vimeo.com\/([0-9]{9})/';
					$pattern = '/^(https?:\/\/)?(www\.)?(youtube\.com\/(watch\?v=|shorts\/)|youtu\.be\/)([a-zA-Z0-9_-]{11})$|^(https?:\/\/)?(www\.)?vimeo\.com\/(\d+)$/';
					if ( is_array( $rawValue ) ) {
						$filtered = array_filter( $rawValue,
							function ( $url ) use ( $pattern ) {
								return preg_match( $pattern, $url );
							} );
						if ( !empty( $filtered ) ) {
							$sanitize_value = array_map( 'esc_url_raw', $filtered );
						}
					} elseif ( preg_match( $pattern, $rawValue ) ) {
						$sanitize_value[] = esc_url_raw( $rawValue );
					}
				}
				break;
			case 'business_hours':
				$sanitize_value = null;
				$timeFormat = !empty( $field['time_format'] ) ? $field['time_format'] : 'H:i';
				$isActive = !empty( $rawValue['active'] ) && filter_var( $rawValue['active'], FILTER_VALIDATE_BOOLEAN );
				if ( $isActive ) {
					$bhs = [
						'active' => true,
						// 'timezone' => ! empty( $rawValue['type'] ) ? sanitize_text_field( $rawValue['timezone'] ) : '',
						'type'   => !empty( $rawValue['type'] ) && !empty( $rawValue['days'] ) && $rawValue['type'] === 'selective' ? 'selective' : 247
					];
					if ( $bhs['type'] === 'selective' && !empty( $rawValue['days'] ) ) {
						$days = [];
						foreach ( $rawValue['days'] as $day_key => $day ) {
							if ( !empty( $day['open'] ) ) {
								$days[$day_key]['open'] = true;
								if ( !empty( $day['times'] ) && is_array( $day['times'] ) ) {
									$newTimes = [];
									foreach ( $day['times'] as $time ) {
										if ( !empty( $time['start'] ) && !empty( $time['end'] ) ) {
											$start = Utility::formatTime( $time['start'], 'H:i', $timeFormat );
											$end = Utility::formatTime( $time['end'], 'H:i', $timeFormat );
											if ( $start && $end ) {
												$newTimes[] = [
													'start' => $start,
													'end'   => $end
												];
											}
										}
									}
									if ( !empty( $newTimes ) ) {
										$days[$day_key]['times'] = $newTimes;
									}
								}
							}

							if ( !empty( $days ) ) {
								$bhs['days'] = $days;
							}
						}
					}
					if ( 'selective' === $bhs['type'] && empty( $bhs['days'] ) ) {
						$bhs['type'] = 247;
					}

					if ( !empty( $rawValue['special'] ) && is_array( $rawValue['special'] ) ) {
						$tempDateList = [];
						$newSBhs = [];
						foreach ( $rawValue['special'] as $sbh ) {
							if ( !empty( $sbh['date'] ) && !isset( $tempDateList[$sbh['date']] ) && $dateObj = Utility::sanitizedDateObj( $sbh['date'] ) ) {
								$date = $dateObj->format( 'Y-m-d' );
								$tempDateList[$date] = $date;
								$newSbh = [
									'date'  => $date,
									'occur' => !empty( $sbh['occur'] ) && $sbh['occur'] === 'once' ? 'once' : 'repeat'
								];
								if ( !empty( $sbh['open'] ) ) {
									$newSbh['open'] = true;
									if ( is_array( $sbh['times'] ) && !empty( $sbh['times'] ) ) {
										$newTimes = [];
										foreach ( $sbh['times'] as $time ) {
											if ( !empty( $time['start'] ) && !empty( $time['end'] ) ) {
												$start = Utility::formatTime( $time['start'], 'H:i', $timeFormat );
												$end = Utility::formatTime( $time['end'], 'H:i', $timeFormat );
												if ( $start && $end ) {
													$newTimes[] = [
														'start' => $start,
														'end'   => $end
													];
												}
											}
										}
										if ( !empty( $newTimes ) ) {
											$newSbh['times'] = $newTimes;
										}
									}
								} else {
									$newSbh['open'] = false;
								}
								$newSBhs[] = $newSbh;
							}
						}
						$bhs['special'] = !empty( $newSBhs ) ? $newSBhs : '';
					}
					$sanitize_value = $bhs;
				}
				break;
			case 'switch':
				$sanitize_value = 'yes' === $rawValue ? 'yes' : 'no';
				break;
			case 'repeater':
				$sanitize_value = [];
				if ( is_array( $field['fields'] ) && !empty( $field['fields'] ) && is_array( $rawValue ) && !empty( $rawValue ) ) {
					$oldValues = is_a( $listing, Listing::class ) ? get_post_meta( $listing->get_id(), $field['name'], true ) : [];

					foreach ( $rawValue as $_repeaterIndex => $repeaterValues ) {
						$itemValues = [];
						foreach ( $field['fields'] as $_repeaterFieldIndex => $repeaterField ) {
							if ( empty( $repeaterField['name'] ) ) {
								continue;
							}
							$_value = $repeaterValues[$repeaterField['name']] ?? '';
							if ( 'file' === $repeaterField['element'] ) {
								$value = !empty( $oldValues[$_repeaterIndex][$repeaterField['name']] )
									? $oldValues[$_repeaterIndex][$repeaterField['name']] : '';
								// if ( ! empty( $_value ) && is_array( $_value ) ) {
								// $attachment_ids = array_map( function ( $_item ) {
								// return ! empty( $_item['uid'] ) ? absint( $_item['uid'] ) : absint( $_item );
								// },
								// $_value );
								// if ( ! empty( $attachment_ids ) ) {
								// $value = $attachment_ids;
								// }
								// }
							} else {
								$value = self::sanitizeFieldValue( $_value, $repeaterField );
							}
							if ( '' !== $value ) {
								$itemValues[$repeaterField['name']] = $value;
							}
						}
						if ( !empty( $itemValues ) ) {
							$sanitize_value[] = $itemValues;
						}
					}
				}
				break;
			case 'phone':
			case 'whatsapp':
				$sanitize_value = sanitize_text_field( wp_unslash( $rawValue ) );
				// A dial-code-only value (country selected but no number typed) must not be
				// stored, otherwise the frontend shows an empty "+1"-style ghost number.
				if ( ! Functions::phone_number_has_local_part( $sanitize_value ) ) {
					$sanitize_value = '';
				}
				break;
			default:
				$sanitize_value = is_array( $rawValue ) || is_object( $rawValue ) ? map_deep( $rawValue,
					function ( $_rValue ) {
						return sanitize_text_field( wp_unslash( $_rValue ) );
					} ) : sanitize_text_field( wp_unslash( $rawValue ) );
				break;
		}

		return apply_filters( 'rtcl_fb_sanitize_field_' . $element, $sanitize_value, $rawValue, $field );
	}

	/**
	 * @param array $fields
	 *
	 * @return array
	 */
	public static function reOrderCustomField( $fields ): array {
		if ( !is_array( $fields ) || empty( $fields ) ) {
			return [];
		}

		usort( $fields,
			function ( $a, $b ) {
				$aOrder = !empty( $a['order'] ) ? absint( $a['order'] ) : 0;
				$bOrder = !empty( $b['order'] ) ? absint( $b['order'] ) : 0;

				return $aOrder <=> $bOrder;
			} );

		return $fields;
	}

	/**
	 * @param string|int|array $directory
	 *
	 * @return array
	 */
	public static function getDirectoryData( $directory = '' ) {
		$data = [
			FBField::PRESET   => [],
			FBField::CUSTOM   => [],
			FBField::SECTIONS => []
		];
		if ( $directory === 'all' || is_array( $directory ) ) {
			if ( is_array( $directory ) ) {
				$directoryIds = !empty( $directory ) ? array_filter( array_map( 'absint', $directory ) ) : [];
				if ( !empty( $directoryIds ) ) {
					$allForms = Form::query()->where( 'status', 'publish' )->where( 'id', 'in', $directoryIds )->order_by( 'created_at', 'DESC' )->get();
				} else {
					$allForms = [];
				}
			} else {
				$allForms = Form::query()->where( 'status', 'publish' )->order_by( 'created_at', 'DESC' )->get();
			}
			if ( !empty( $allForms ) ) {
				foreach ( $allForms as $_form ) {
					$_form = apply_filters( 'rtcl_fb_form', $_form );
					if ( !empty( $_form->sections ) ) {
						$data['sections'] = array_merge( $data['sections'], $_form->sections );
					}
					$_fields = $_form->fields;
					if ( !empty( $_fields ) ) {
						foreach ( $_fields as $field ) {
							if ( empty( $field['name'] ) ) {
								continue;
							}
							if ( isset( $field['preset'] ) && $field['preset'] == 1 ) {
								$data['preset'][$field['uuid']] = $field;
							} else {
								$data['custom'][$field['uuid']] = $field;
							}
						}
					}
				}
			}
		} elseif ( $directory ) {
			$form = Form::query()->where( 'status', 'publish' )->find( $directory );
			$form = apply_filters( 'rtcl_fb_form', $form );
			if ( $form ) {
				$_fields = $form->fields;
				if ( !empty( $form->sections ) ) {
					$data['sections'] = array_merge( $data['sections'], $form->sections );
				}
				if ( !empty( $_fields ) ) {
					foreach ( $_fields as $field ) {
						if ( empty( $field['name'] ) ) {
							continue;
						}
						if ( isset( $field['preset'] ) && $field['preset'] == 1 ) {
							$data['preset'][$field['uuid']] = $field;
						} else {
							$data['custom'][$field['uuid']] = $field;
						}
					}
				}
			}
		} else {
			$form = Form::query()->where( 'status', 'publish' )->where( 'default', 1 )->one();
			if ( $form ) {
				$_sections = $form->sections;
				if ( !empty( $_sections ) ) {
					$data['sections'] = array_merge( $data['sections'], $_sections );
				}
				$_fields = $form->fields;
				if ( !empty( $_fields ) ) {
					foreach ( $_fields as $field ) {
						if ( empty( $field['name'] ) ) {
							continue;
						}
						if ( isset( $field['preset'] ) && $field['preset'] == 1 ) {
							$data['preset'][$field['uuid']] = $field;
						} else {
							$data['custom'][$field['uuid']] = $field;
						}
					}
				}
			}
		}

		return $data;
	}

	/**
	 * @param string|int|null $directory
	 *
	 * @return array
	 */
	public static function getDirectoryCustomFields( $directory = '' ) {
		$fields = self::getDirectoryData( $directory );

		return $fields[FBField::CUSTOM];
	}


	/**
	 * @param string $type enum[ 'id', 'uuid']
	 * @param string $value
	 * @param string|integer $directory
	 *
	 * @return mixed|null
	 */
	public function getSectionBy( string $type, string $value, $directory = 'all' ) {
		$type = in_array( $type, [ 'uuid', 'id' ] ) ? $type : 'uuid';
		if ( empty( $value ) ) {
			return null;
		}
		$data = self::getDirectoryData( $directory );
		if ( empty( $data[FBField::SECTIONS] ) ) {
			return null;
		}
		$sections = $data[FBField::SECTIONS];
		if ( 'uuid' === $type ) {
			return !empty( $sections[$value] ) ? $sections[$value] : null;
		}

		foreach ( $sections as $section ) {
			if ( !empty( $section[$type] ) && $section[$type] === $value ) {
				return $section;
			}
		}

		return null;
	}


	/**
	 * @param string $type enum[ 'name', 'uuid', 'element','id']
	 * @param string $value
	 * @param string|integer $directory
	 *
	 * @return mixed|null
	 */
	public static function getFieldBy( string $type, string $value, $directory = 'all' ) {
		$type = in_array( $type, [ 'name', 'uuid', 'element', 'id' ] ) ? $type : 'uuid';
		if ( empty( $value ) ) {
			return null;
		}
		$data = self::getDirectoryData( $directory );
		if ( empty( $data[FBField::PRESET] ) && empty( $data[FBField::CUSTOM] ) ) {
			return null;
		}

		if ( 'uuid' === $type ) {
			if ( !empty( $data[FBField::PRESET][$value] ) ) {
				return $data[FBField::PRESET][$value];
			}
			if ( !empty( $data[FBField::CUSTOM][$value] ) ) {
				return $data[FBField::CUSTOM][$value];
			}
		}

		if ( !empty( $data[FBField::PRESET] ) ) {
			foreach ( $data[FBField::PRESET] as $field ) {
				if ( !empty( $field[$type] ) && $field[$type] === $value ) {
					return $field;
				}
			}
		}

		if ( !empty( $data[FBField::CUSTOM] ) ) {
			foreach ( $data[FBField::CUSTOM] as $field ) {
				if ( !empty( $field[$type] ) && $field[$type] === $value ) {
					return $field;
				}
			}
		}

		return null;
	}

	/**
	 * @param string $type enum[ 'name', 'uuid', 'element','id']
	 * @param string $value
	 * @param array $data
	 *
	 * @return mixed|null
	 */
	public static function getFieldByFromGivenDirectoryData( string $type, string $value, $data = [] ) {
		$type = in_array( $type, [ 'name', 'uuid', 'element', 'id' ] ) ? $type : 'uuid';
		if ( empty( $value ) ) {
			return null;
		}

		if ( empty( $data[FBField::PRESET] ) && empty( $data[FBField::CUSTOM] ) ) {
			return null;
		}

		if ( 'uuid' === $type ) {
			if ( !empty( $data[FBField::PRESET][$value] ) ) {
				return $data[FBField::PRESET][$value];
			}
			if ( !empty( $data[FBField::CUSTOM][$value] ) ) {
				return $data[FBField::CUSTOM][$value];
			}
		}

		if ( !empty( $data[FBField::PRESET] ) ) {
			foreach ( $data[FBField::PRESET] as $field ) {
				if ( !empty( $field[$type] ) && $field[$type] === $value ) {
					return $field;
				}
			}
		}

		if ( !empty( $data[FBField::CUSTOM] ) ) {
			foreach ( $data[FBField::CUSTOM] as $field ) {
				if ( !empty( $field[$type] ) && $field[$type] === $value ) {
					return $field;
				}
			}
		}

		return null;
	}

	/**
	 * @param int $listing_id
	 * @param string $type '','custom', 'preset'
	 *
	 * @return array
	 */
	public static function getFromData( int $listing_id = 0, string $type = '' ): array {
		$data = [
			'preset'   => [],
			'custom'   => [],
			'sections' => []
		];

		$form_id = $listing_id ? absint( get_post_meta( $listing_id, '_rtcl_form_id', true ) ) : 0;
		if ( !empty( $form_id ) ) {
			$form = Form::query()->select( 'fields,sections,id,title,slug' )->find( $form_id )->toArray();
		} else {
			$form = Form::query()->select( 'fields,sections,id,title,slug' )->find( 1, 'default' )->toArray();
		}

		if ( empty( $form ) || empty( $form['fields'] ) ) {
			return $data;
		}
		$data = $form['fields'];

		foreach ( $data as $fieldId => $field ) {
			$name = !empty( $field['name'] ) ? $field['name'] : '';
			if ( empty( $name ) ) {
				continue;
			}
			if ( isset( $field['preset'] ) && $field['preset'] == 1 ) {
				$data['preset'][$name] = $field;
			} else {
				$data['custom'][$name] = $field;
			}
		}

		if ( in_array( $type, [ 'custom', 'preset' ] ) ) {
			return $data[$type];
		}

		return $data;
	}

	static function getFormCustomFields() {
		$data = self::getFromData();

		return $data['custom'];
	}

	/**
	 * @param $uuid
	 * @param $listing_id
	 * @param $form_id
	 *
	 * @return mixed|null
	 */
	static function getFormFieldByUuid( $uuid, $listing_id = null, $form_id = null ) {
		$form_id = $listing_id ? absint( get_post_meta( $listing_id, '_rtcl_form_id', true ) ) : absint( $form_id );
		if ( !empty( $form_id ) ) {
			$form = Form::query()->find( $form_id )->toArray();
		} else {
			$form = Form::query()->find( 1, 'default' )->toArray();
		}

		if ( empty( $form ) || empty( $form['fields'] ) ) {
			return null;
		}

		return !empty( $form['fields'][$uuid] ) ? $form['fields'][$uuid] : null;
	}

	/**
	 * @return array
	 */
	public static function getBackEndi18nOptions() {
		$options = [];

		if ( defined( 'ICL_SITEPRESS_VERSION' ) ) {
			$rawLanguages = apply_filters( 'wpml_active_languages', null, [ 'skip_missing' => 0 ] );
			global $sitepress;
			if ( !empty( $rawLanguages ) ) {
				$default_lang = apply_filters( 'wpml_default_language', null );
				$languages = [];
				foreach ( $rawLanguages as $language ) {
					$code = $language['code'];
					$lng = $sitepress->get_language_details( $code );
					$languages[$code] = [
						'default'          => $default_lang === $code,
						'code'             => $code,
						'display_name'     => $lng['display_name'],
						'native_name'      => $language['native_name'],
						'country_flag_url' => $language['country_flag_url'] ?? '',
						'translated_name'  => $language['translated_name'] ?? '',
						'default_locale'   => $language['default_locale'] ?? '',
					];
				}
				$options['languages'] = $languages;
				$options['default'] = $default_lang;
			}
		}
		if ( !empty( $options ) ) {
			$options['fields'] = AvailableFields::translatableFields();
			$options['formFields'] = AvailableFields::translatableFormFields();
		}

		return apply_filters( 'rtcl_fb_back_end_i18n_options', $options );
	}

	/**
	 * @return array
	 */
	public static function getFrontEndi18nOptions() {
		$options = [];

		if ( defined( 'ICL_SITEPRESS_VERSION' ) ) {
			$options = [
				'default' => apply_filters( 'wpml_default_language', null ),
				'current' => apply_filters( 'wpml_current_language', null )
			];
		}

		return apply_filters( 'rtcl_fb_front_end_i18n_options', $options );
	}


	public static function getOption( $key = '', $default = null ) {
		$options = get_option( 'rtcl_fb_options', [] );

		if ( !$key ) {
			return $options;
		}

		return $options[$key] ?? $default;
	}

	/**
	 * @return array|array[]
	 */
	public static function getWeekDays() {
		$days = Options::get_week_days();

		$updatedDays = [];
		foreach ( $days as $dayIndex => $day ) {
			$updatedDays[] = [
				'day'      => $day,
				'dayIndex' => $dayIndex
			];
		}

		return $updatedDays;
	}

	/**
	 * @param array | string| null $value
	 * @param FBField $field
	 *
	 * @return mixed
	 */
	public static function getFormattedFieldHtml( $value, FBField $field ) {
		$html = is_array( $value ) ? '' : $value;
		if ( $field->getElement() === 'color_picker' ) {
			$html = sprintf( '<span class="cfp-color rtcl-slf-color" style="background-color: %s;"></span>', esc_attr( $value ) );
		} elseif ( in_array( $field->getElement(), [ 'select', 'radio', 'checkbox' ] ) ) {
			$options = $field->getOptions();
			$enable_icon_class = $field->getData( 'enable_icon_class', false );
			if ( $field->getElement() === 'checkbox' ) {
				if ( is_array( $value ) && !empty( $value ) ) {
					$items = [];
					foreach ( $options as $option ) {
						if ( !empty( $option['value'] ) && in_array( $option['value'], $value ) ) {
							$items[] = sprintf( '<span class="rtcl-cfp-vi %s">%s%s</span>',
								!empty( $option['icon_class'] ) && $enable_icon_class ? 'has-icon' : 'no-icon',
								!empty( $option['icon_class'] ) && $enable_icon_class ? '<i class="' . esc_attr( $option['icon_class'] ) . '"></i>' : '',
								esc_html( $option['label'] ) );

						}
					}
					$html = !empty( $items ) ? implode( '<span class="delimiter">,</span>', $items ) : '';
				}
			} else {
				foreach ( $options as $option ) {
					if ( !empty( $option['value'] ) && $option['value'] == $value ) {
						$html = sprintf( '<span class="rtcl-cfp-vi">%s%s</span>',
							!empty( $option['icon_class'] ) && $enable_icon_class ? '<i class="' . esc_attr( $option['icon_class'] ) . '"></i>' : '',
							esc_html( $option['label'] ) );
						break;
					}
				}
			}
		} elseif ( $field->getElement() === 'textarea' ) {
			if ( 'textarea' === $field->getData( 'editor_type', 'textarea' ) ) {
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				$html = nl2br( wp_strip_all_tags( $value ) );
			} else {
				// wp_editor content: balance unclosed tags and apply wpautop for proper rendering.
				// Values saved before script hooks were stripped on save are cleaned here.
				$html = wpautop( force_balance_tags( Functions::sanitize_listing_html( (string) $value ) ) );
			}
		} elseif ( $field->getElement() === 'file' ) {
			if ( !empty( $value ) && is_array( $value ) ) {
				$html = '';
				foreach ( $value as $file ) {
					if ( empty( $file['mime_type'] ) ) {
						continue;
					}
					$mime_type = $file['mime_type'];

					if ( str_starts_with( $mime_type, 'image/' ) ) {
						$thumbnailUrl = wp_get_attachment_image_url( $file['uid'] );
						if ( $thumbnailUrl ) {
							// Full size lets the single page open the image in the gallery lightbox.
							$fullImage = wp_get_attachment_image_src( $file['uid'], 'full' );
							$html      .= sprintf( '<div class="rtcl-file-item rtcl-file-item-image" data-type="%s"><a href="%s" target="_blank" data-width="%d" data-height="%d"><img class="" src="%s" alt="%s"/></a></div>',
								esc_attr( $mime_type ), esc_url( $file['url'] ), ! empty( $fullImage[1] ) ? absint( $fullImage[1] ) : 0,
								! empty( $fullImage[2] ) ? absint( $fullImage[2] ) : 0, esc_url( $thumbnailUrl ), esc_html( $file['name'] ) );
						}
					} elseif ( str_starts_with( $mime_type, 'audio/' ) ) {
						$html .= sprintf( '<div class="rtcl-file-item  rtcl-file-item-audio" data-type="%s"><i class="rtcl-icon rtcl-icon-music"></i><a href="%s" target="_blank">%s</a></div>',
							esc_attr( $mime_type ), esc_url( $file['url'] ), esc_html( $file['name'] ) );
					} elseif ( str_starts_with( $mime_type, 'video/' ) ) {
						$html .= sprintf( '<div class="rtcl-file-item rtcl-file-item-video" data-type="%s"><i class="rtcl-icon rtcl-icon-video"></i><a href="%s" target="_blank">%s</a></div>',
							esc_attr( $mime_type ), esc_url( $file['url'] ), esc_html( $file['name'] ) );
					} elseif ( str_starts_with( $mime_type, 'application/' ) ) {
						$ext = explode( '/', $mime_type )[1];
						if ( $ext === 'pdf' ) {
							$iconClass = 'rtcl-icon-file-pdf';
						} elseif ( in_array( $ext, [ 'zip', 'gz', 'gzip', 'rar', '7z' ] ) ) {
							$iconClass = 'rtcl-icon-file-archive';
						} else {
							$iconClass = 'rtcl-icon-doc';
						}
						$html .= sprintf( '<div class="rtcl-file-item" data-type="%s"><i class="rtcl-icon %s"></i><a href="%s" target="_blank">%s</a></div>',
							esc_attr( $mime_type ), esc_attr( $iconClass ), esc_url( $file['url'] ), esc_html( $file['name'] ) );
					} else {
						$html .= sprintf( '<div class="rtcl-file-item rtcl-file-item-attachment" data-type="%s"><i class="rtcl-icon rtcl-icon-attach"></i><a href="%s" target="_blank">%s</a></div>',
							esc_attr( $mime_type ), esc_url( $file['url'] ), esc_html( $file['name'] ) );
					}
				}
				if ( !empty( $html ) ) {
					$html = sprintf( '<div class="rtcl-file-items">%s</div>', $html );
				}
			}
		}

		return apply_filters( 'rtcl_fb_custom_field_value_html', $html, $value, $field );
	}

	public static function generateRandomString(): string {
		return dechex( wp_rand() );
	}

	public static function isEnableSlugBuilder( Form $form ): bool {
		$sb = $form->getSlugBuilder();
		return !empty( $sb['active'] ) && ( !empty( $sb['path_segments'] ) || !empty( $sb['slug_fields'] ) );
	}

	/**
	 * Sanitize a single slug part: replace underscores/hyphens/spaces with $sep,
	 * strip non-alphanumeric chars, collapse consecutive separators.
	 */
	private static function sanitizeSlugPart( string $value, string $sep ): string {
		$v       = strtolower( wp_strip_all_tags( $value ) );
		$v       = preg_replace( '/[\s_\-]+/', $sep, $v );
		$sep_esc = preg_quote( $sep, '/' );
		$v       = preg_replace( '/[^a-z0-9' . $sep_esc . ']+/', '', $v );
		$v       = preg_replace( '/' . $sep_esc . '+/', $sep, $v );
		return trim( $v, $sep );
	}

	public static function generateSlugFromBuilder( Form $form, array $postData, int $listing_id = 0 ): string {
		$sb    = $form->getSlugBuilder();
		$gsep  = ( $sb['separator'] ?? '' ) !== '' ? $sb['separator'] : '-';
		$parts = [];

		foreach ( $sb['slug_fields'] ?? [] as $seg ) {
			$field_uuid = $seg['field_uuid'] ?? '';
			$sep        = ( $seg['separator'] ?? '' ) !== '' ? $seg['separator'] : $gsep;

			if ( $field_uuid === '__custom__' ) {
				$value = self::sanitizeSlugPart( sanitize_text_field( $seg['value'] ?? '' ), $sep );
			} elseif ( $field_uuid === '__listing_id__' ) {
				$value = $listing_id ? (string) $listing_id : '';
			} else {
				$field = $form->getFieldByUuid( $field_uuid );
				if ( !$field ) {
					continue;
				}
				$raw = $postData[ $field['name'] ] ?? '';
				if ( is_array( $raw ) ) {
					$raw  = array_values( array_filter( array_map( 'strval', $raw ) ) );
					$pick = $seg['item_pick'] ?? 'first';
					if ( $pick === 'first' ) {
						$raw = $raw[0] ?? '';
					} elseif ( $pick === 'last' ) {
						$raw = end( $raw ) ?: '';
					} else {
						$raw = implode( $sep, array_map( fn( $v ) => self::sanitizeSlugPart( $v, $sep ), $raw ) );
					}
				}
				$value = is_array( $raw ) ? '' : self::sanitizeSlugPart( (string) $raw, $sep );
			}

			if ( $value === '' ) {
				continue;
			}
			$parts[] = [
				'value' => ( $seg['prefix'] ?? '' ) . $value . ( $seg['postfix'] ?? '' ),
				'sep'   => $sep,
			];
		}

		$result = '';
		$count  = count( $parts );
		foreach ( $parts as $i => $p ) {
			$result .= $p['value'];
			if ( $i < $count - 1 ) {
				$result .= $p['sep'];
			}
		}

		return sanitize_title( $result );
	}

	public static function buildSlugBuilderUrl( Form $form, \WP_Post $post ): string {
		$sb       = $form->getSlugBuilder();
		$segments = [];

		foreach ( $sb['path_segments'] ?? [] as $seg ) {
			if ( ( $seg['type'] ?? '' ) === 'custom' ) {
				$val = sanitize_text_field( $seg['value'] ?? '' );
				if ( $val !== '' ) {
					$segments[] = $val;
				}
				continue;
			}
			$taxonomy = $seg['type'] === 'category' ? rtcl()->category : rtcl()->location;
			$terms    = wp_get_post_terms( $post->ID, $taxonomy, [ 'orderby' => 'parent', 'order' => 'ASC' ] );
			if ( empty( $terms ) || is_wp_error( $terms ) ) {
				continue;
			}
			$pick = $seg['item_pick'] ?? 'all';
			if ( $pick === 'first' ) {
				$slugs = [ $terms[0]->slug ];
			} elseif ( $pick === 'last' ) {
				$slugs = [ end( $terms )->slug ];
			} else {
				$slugs = wp_list_pluck( $terms, 'slug' );
			}
			$prefix  = $seg['prefix'] ?? '';
			$postfix = $seg['postfix'] ?? '';
			$segments[] = $prefix . implode( '/', $slugs ) . $postfix;
		}

		$segments[] = $post->post_name;

		return home_url( '/' . implode( '/', array_filter( $segments ) ) . '/' );
	}
}