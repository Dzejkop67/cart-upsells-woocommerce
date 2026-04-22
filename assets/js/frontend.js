document.addEventListener( 'DOMContentLoaded', function () {
	const initUpsellsSection = function ( section ) {
		if ( ! section || '1' === section.dataset.cuwInitialized ) {
			return;
		}

		const viewport = section.querySelector( '.cuw-carousel__viewport' );
		const track = section.querySelector( '.cuw-carousel__track' );
		const previousButtons = Array.from( section.querySelectorAll( '.cuw-carousel__nav--prev' ) );
		const nextButtons = Array.from( section.querySelectorAll( '.cuw-carousel__nav--next' ) );
		const pagination = section.querySelector( '.cuw-carousel__pagination' );
		const originalCards = track ? Array.from( track.querySelectorAll( '.cuw-card' ) ) : [];
		let renderedCards = originalCards.slice();
		let paginationDots = [];
		let loopEnabled = false;
		let leadingCloneCount = 0;
		let snapPositions = [];
		let targetSnapIndex = 0;
		let lockSnapIndex = false;
		let scrollSettleTimer = null;
		let isPointerDown = false;
		let isDragging = false;
		let shouldSuppressClick = false;
		let activePointerId = null;
		let dragStartX = 0;
		let dragStartY = 0;
		let dragStartScrollLeft = 0;
		let dragStartSnapIndex = 0;
		let dragCurrentDeltaX = 0;
		let touchLockAxis = '';
		let touchStartX = 0;
		let touchStartY = 0;
		let resizeFrameId = null;
		let observedViewportWidth = 0;
		const dragThreshold = 6;
		const bufferCycles = 2;

		if ( ! viewport || ! track || ! originalCards.length || ! previousButtons.length || ! nextButtons.length ) {
			return;
		}

		section.dataset.cuwInitialized = '1';

		originalCards.forEach( function ( card, index ) {
			card.setAttribute( 'data-cuw-source-index', String( index ) );
		} );

		const getConfiguredColumns = function ( key, fallbackValue ) {
			const configuredValue = parseInt( section.dataset[ key ], 10 );

			return Number.isFinite( configuredValue ) && configuredValue > 0 ? configuredValue : fallbackValue;
		};

		const getColumnsCount = function () {
			const desktopColumns = getConfiguredColumns( 'cuwColumnsDesktop', 3 );
			const tabletColumns = getConfiguredColumns( 'cuwColumnsTablet', 2 );
			const mobileColumns = getConfiguredColumns( 'cuwColumnsMobile', 1 );

			if ( window.innerWidth <= 767 ) {
				return mobileColumns;
			}

			if ( window.innerWidth <= 1024 ) {
				return tabletColumns;
			}

			return desktopColumns;
		};

		const getRenderedCards = function () {
			return Array.from( track.querySelectorAll( '.cuw-card' ) );
		};

		const getTrackGap = function () {
			const sectionStyles = window.getComputedStyle( section );
			const explicitGap = parseFloat( sectionStyles.getPropertyValue( '--cuw-gap' ) );

			if ( Number.isFinite( explicitGap ) ) {
				return explicitGap;
			}

			const styles = window.getComputedStyle( track );
			const gapCandidates = [ styles.gap, styles.columnGap, styles.rowGap ];

			for ( let index = 0; index < gapCandidates.length; index++ ) {
				const parsedValue = parseFloat( gapCandidates[ index ] );

				if ( Number.isFinite( parsedValue ) && parsedValue > 0 ) {
					return parsedValue;
				}
			}

			return 0;
		};

		const getMaxScrollLeft = function () {
			return Math.max( 0, viewport.scrollWidth - viewport.clientWidth );
		};

		const getNormalizedIndex = function ( renderedIndex ) {
			const originalCount = originalCards.length;

			if ( ! originalCount ) {
				return 0;
			}

			return ( ( renderedIndex - leadingCloneCount ) % originalCount + originalCount ) % originalCount;
		};

		const getCentralIndexForNormalized = function ( normalizedIndex ) {
			return leadingCloneCount + normalizedIndex;
		};

		const getNearestSnapIndex = function ( scrollLeft ) {
			if ( ! snapPositions.length ) {
				return 0;
			}

			let nearestIndex = 0;
			let nearestDelta = Math.abs( snapPositions[ 0 ] - scrollLeft );

			snapPositions.forEach( function ( position, index ) {
				const delta = Math.abs( position - scrollLeft );

				if ( delta < nearestDelta ) {
					nearestDelta = delta;
					nearestIndex = index;
				}
			} );

			return nearestIndex;
		};

		const syncRenderedCards = function () {
			renderedCards = getRenderedCards();
		};

		const createClone = function ( card ) {
			const clone = card.cloneNode( true );

			clone.setAttribute( 'data-cuw-clone', '1' );

			return clone;
		};

		const teardownLoopTrack = function () {
			Array.from( track.querySelectorAll( '[data-cuw-clone="1"]' ) ).forEach( function ( clone ) {
				clone.remove();
			} );

			leadingCloneCount = 0;
			syncRenderedCards();
		};

		const buildLoopTrack = function () {
			const shouldLoop = originalCards.length > getColumnsCount();

			teardownLoopTrack();
			loopEnabled = shouldLoop;

			if ( ! loopEnabled ) {
				return;
			}

			const prependFragment = document.createDocumentFragment();
			const appendFragment = document.createDocumentFragment();

			for ( let cycle = 0; cycle < bufferCycles; cycle++ ) {
				originalCards.forEach( function ( card ) {
					prependFragment.appendChild( createClone( card ) );
				} );
			}

			for ( let cycle = 0; cycle < bufferCycles; cycle++ ) {
				originalCards.forEach( function ( card ) {
					appendFragment.appendChild( createClone( card ) );
				} );
			}

			track.insertBefore( prependFragment, track.firstChild );
			track.appendChild( appendFragment );

			leadingCloneCount = originalCards.length * bufferCycles;
			syncRenderedCards();
		};

		const setCardWidths = function () {
			const columns = getColumnsCount();
			const gap = getTrackGap();
			const viewportWidth = viewport.clientWidth || viewport.getBoundingClientRect().width;
			const minimumCardWidth = 1 === columns ? 0 : 220;
			const cardWidth = Math.max( minimumCardWidth, ( viewportWidth - gap * ( columns - 1 ) ) / columns );

			renderedCards.forEach( function ( card ) {
				card.style.setProperty( '--cuw-card-width', cardWidth.toFixed( 3 ) + 'px' );
			} );
		};

		const buildSnapPositions = function () {
			const maxScrollLeft = getMaxScrollLeft();

			snapPositions = renderedCards
				.map( function ( card ) {
					return Math.min( card.offsetLeft, maxScrollLeft );
				} )
				.filter( function ( position, index, items ) {
					return 0 === index || Math.abs( position - items[ index - 1 ] ) > 1;
				} );

			if ( ! snapPositions.length ) {
				snapPositions = [ 0 ];
			}

			targetSnapIndex = Math.max( 0, Math.min( targetSnapIndex, snapPositions.length - 1 ) );
		};

		const normalizeTargetToMiddle = function () {
			if ( ! loopEnabled || ! snapPositions.length ) {
				return;
			}

			const normalizedIndex = getNormalizedIndex( targetSnapIndex );
			const middleIndex = getCentralIndexForNormalized( normalizedIndex );

			if ( targetSnapIndex === middleIndex ) {
				return;
			}

			targetSnapIndex = middleIndex;
			lockSnapIndex = false;
			viewport.scrollLeft = snapPositions[ middleIndex ] || 0;
		};

		const updateButtons = function () {
			const canScroll = loopEnabled || originalCards.length > getColumnsCount();
			const resolvedIndex = lockSnapIndex ? targetSnapIndex : getNearestSnapIndex( viewport.scrollLeft );

			section.classList.toggle( 'is-static', ! canScroll );

			const activePaginationIndex = loopEnabled
				? getNormalizedIndex( resolvedIndex )
				: Math.max( 0, Math.min( resolvedIndex, paginationDots.length - 1 ) );

			paginationDots.forEach( function ( dot, index ) {
				const isActive = index === activePaginationIndex;

				dot.classList.toggle( 'is-active', isActive );
				dot.setAttribute( 'aria-current', isActive ? 'true' : 'false' );
			} );

			if ( loopEnabled ) {
				previousButtons.forEach( function ( button ) {
					button.disabled = false;
				} );
				nextButtons.forEach( function ( button ) {
					button.disabled = false;
				} );

				return;
			}

			previousButtons.forEach( function ( button ) {
				button.disabled = ! canScroll || resolvedIndex <= 0;
			} );
			nextButtons.forEach( function ( button ) {
				button.disabled = ! canScroll || resolvedIndex >= snapPositions.length - 1;
			} );
		};

		const buildPagination = function () {
			if ( ! pagination ) {
				return;
			}

			pagination.innerHTML = '';
			paginationDots = [];

			if ( originalCards.length <= getColumnsCount() ) {
				return;
			}

			originalCards.forEach( function ( card, index ) {
				const dot = document.createElement( 'button' );
				const paginationLabel = window.cuwFrontend && window.cuwFrontend.paginationLabel ? window.cuwFrontend.paginationLabel : 'Przejdz do slajdu %d';

				dot.type = 'button';
				dot.className = 'cuw-carousel__pagination-dot';
				dot.setAttribute( 'aria-label', paginationLabel.replace( '%d', String( index + 1 ) ) );
				dot.setAttribute( 'aria-current', 'false' );
				dot.addEventListener( 'click', function () {
					if ( loopEnabled ) {
						scrollToSnapIndex( getCentralIndexForNormalized( index ), 'smooth' );

						return;
					}

					scrollToSnapIndex( index, 'smooth' );
				} );

				pagination.appendChild( dot );
				paginationDots.push( dot );
			} );
		};

		const scrollToSnapIndex = function ( nextIndex, behavior ) {
			const safeBehavior = behavior || 'smooth';
			const clampedIndex = Math.max( 0, Math.min( nextIndex, snapPositions.length - 1 ) );

			targetSnapIndex = clampedIndex;
			lockSnapIndex = 'smooth' === safeBehavior;

			viewport.scrollTo( {
				left: snapPositions[ targetSnapIndex ] || 0,
				behavior: safeBehavior,
			} );

			if ( 'smooth' !== safeBehavior ) {
				lockSnapIndex = false;
			}

			updateButtons();
		};

		const getSwipeCommitThreshold = function () {
			if ( snapPositions.length > 1 && snapPositions[ 1 ] > snapPositions[ 0 ] ) {
				return Math.max( 36, Math.min( 84, ( snapPositions[ 1 ] - snapPositions[ 0 ] ) * 0.18 ) );
			}

			return 48;
		};

		const goToNext = function () {
			if ( loopEnabled ) {
				if ( targetSnapIndex >= snapPositions.length - originalCards.length ) {
					normalizeTargetToMiddle();
				}

				scrollToSnapIndex( targetSnapIndex + 1, 'smooth' );

				return;
			}

			scrollToSnapIndex( targetSnapIndex + 1, 'smooth' );
		};

		const goToPrevious = function () {
			if ( loopEnabled ) {
				if ( targetSnapIndex < originalCards.length ) {
					normalizeTargetToMiddle();
				}

				scrollToSnapIndex( targetSnapIndex - 1, 'smooth' );

				return;
			}

			scrollToSnapIndex( targetSnapIndex - 1, 'smooth' );
		};

		const initializeLayout = function () {
			const previousNormalizedIndex = loopEnabled ? getNormalizedIndex( targetSnapIndex ) : targetSnapIndex;

			buildLoopTrack();
			setCardWidths();
			buildSnapPositions();
			buildPagination();

			if ( loopEnabled ) {
				targetSnapIndex = getCentralIndexForNormalized( previousNormalizedIndex );
				scrollToSnapIndex( targetSnapIndex, 'auto' );
			} else {
				targetSnapIndex = Math.max( 0, Math.min( previousNormalizedIndex, snapPositions.length - 1 ) );
				scrollToSnapIndex( targetSnapIndex, 'auto' );
			}

			updateButtons();
		};

		const requestLayoutRefresh = function ( force ) {
			const nextViewportWidth = Math.round( viewport.getBoundingClientRect().width );

			if ( nextViewportWidth <= 0 ) {
				return;
			}

			if ( ! force && nextViewportWidth === observedViewportWidth ) {
				return;
			}

			observedViewportWidth = nextViewportWidth;

			if ( resizeFrameId ) {
				window.cancelAnimationFrame( resizeFrameId );
			}

			resizeFrameId = window.requestAnimationFrame( function () {
				resizeFrameId = null;
				initializeLayout();
			} );
		};

		section.cuwRefreshLayout = requestLayoutRefresh;

		const preventMouseFocusOnNav = function ( event ) {
			event.preventDefault();
		};

		previousButtons.forEach( function ( button ) {
			button.addEventListener( 'mousedown', preventMouseFocusOnNav );
			button.addEventListener( 'click', function () {
				goToPrevious();
			} );
		} );

		nextButtons.forEach( function ( button ) {
			button.addEventListener( 'mousedown', preventMouseFocusOnNav );
			button.addEventListener( 'click', function () {
				goToNext();
			} );
		} );

		const stopDragging = function ( event ) {
			if ( null !== activePointerId && event && undefined !== event.pointerId && event.pointerId !== activePointerId ) {
				return;
			}

			if ( isDragging ) {
				const dragDelta = dragCurrentDeltaX;
				const shouldCommitSwipe = Math.abs( dragDelta ) >= getSwipeCommitThreshold();

				section.classList.remove( 'is-dragging' );
				shouldSuppressClick = true;
				lockSnapIndex = false;

				if ( shouldCommitSwipe ) {
					scrollToSnapIndex( dragStartSnapIndex + ( dragDelta < 0 ? 1 : -1 ), 'smooth' );
				} else {
					scrollToSnapIndex( dragStartSnapIndex, 'smooth' );
				}

				window.setTimeout( function () {
					shouldSuppressClick = false;
				}, 0 );
			}

			isPointerDown = false;
			isDragging = false;
			activePointerId = null;
			dragCurrentDeltaX = 0;
		};

		viewport.addEventListener( 'pointerdown', function ( event ) {
			if ( 'mouse' === event.pointerType && 0 !== event.button ) {
				return;
			}

			if ( event.target.closest( '.cuw-card__actions .button, .cuw-card__actions .added_to_cart' ) ) {
				return;
			}

			if ( event.target.closest( '.cuw-carousel__nav' ) ) {
				return;
			}

			isPointerDown = true;
			isDragging = false;
			lockSnapIndex = false;
			activePointerId = event.pointerId;
			dragStartX = event.clientX;
			dragStartY = event.clientY;
			dragStartScrollLeft = viewport.scrollLeft;
			dragCurrentDeltaX = 0;

			if ( loopEnabled ) {
				normalizeTargetToMiddle();
				dragStartScrollLeft = viewport.scrollLeft;
			}

			dragStartSnapIndex = getNearestSnapIndex( dragStartScrollLeft );

			if ( viewport.setPointerCapture ) {
				viewport.setPointerCapture( event.pointerId );
			}
		} );

		viewport.addEventListener( 'pointermove', function ( event ) {
			if ( ! isPointerDown || event.pointerId !== activePointerId ) {
				return;
			}

			const deltaX = event.clientX - dragStartX;
			const deltaY = event.clientY - dragStartY;

			dragCurrentDeltaX = deltaX;

			if ( ! isDragging ) {
				if ( Math.abs( deltaX ) <= dragThreshold || Math.abs( deltaX ) <= Math.abs( deltaY ) ) {
					return;
				}

				isDragging = true;
				section.classList.add( 'is-dragging' );
			}

			event.preventDefault();
			viewport.scrollLeft = Math.max( 0, Math.min( dragStartScrollLeft - deltaX, getMaxScrollLeft() ) );
			window.requestAnimationFrame( updateButtons );
		} );

		viewport.addEventListener( 'pointerup', stopDragging );
		viewport.addEventListener( 'pointercancel', stopDragging );
		viewport.addEventListener( 'lostpointercapture', stopDragging );

		viewport.addEventListener(
			'touchstart',
			function ( event ) {
				if ( ! event.touches.length ) {
					return;
				}

				if ( event.target.closest( '.cuw-card__actions .button, .cuw-card__actions .added_to_cart, .cuw-carousel__nav' ) ) {
					return;
				}

				touchLockAxis = '';
				touchStartX = event.touches[ 0 ].clientX;
				touchStartY = event.touches[ 0 ].clientY;
			},
			{ passive: true }
		);

		viewport.addEventListener(
			'touchmove',
			function ( event ) {
				if ( ! event.touches.length ) {
					return;
				}

				if ( event.target.closest( '.cuw-card__actions .button, .cuw-card__actions .added_to_cart, .cuw-carousel__nav' ) ) {
					return;
				}

				const deltaX = event.touches[ 0 ].clientX - touchStartX;
				const deltaY = event.touches[ 0 ].clientY - touchStartY;

				if ( ! touchLockAxis ) {
					if ( Math.abs( deltaX ) <= 4 && Math.abs( deltaY ) <= 4 ) {
						return;
					}

					touchLockAxis = Math.abs( deltaX ) > Math.abs( deltaY ) ? 'x' : 'y';
				}

				if ( 'x' === touchLockAxis ) {
					event.preventDefault();
				}
			},
			{ passive: false }
		);

		const resetTouchLock = function () {
			touchLockAxis = '';
		};

		viewport.addEventListener( 'touchend', resetTouchLock, { passive: true } );
		viewport.addEventListener( 'touchcancel', resetTouchLock, { passive: true } );

		viewport.addEventListener(
			'click',
			function ( event ) {
				if ( ! shouldSuppressClick ) {
					return;
				}

				event.preventDefault();
				event.stopPropagation();
				shouldSuppressClick = false;
			},
			true
		);

		track.addEventListener( 'dragstart', function ( event ) {
			if ( event.target.closest( '.cuw-card__image, .cuw-card__title a' ) ) {
				event.preventDefault();
			}
		} );

		viewport.addEventListener(
			'scroll',
			function () {
				window.clearTimeout( scrollSettleTimer );
				scrollSettleTimer = window.setTimeout( function () {
					targetSnapIndex = getNearestSnapIndex( viewport.scrollLeft );
					lockSnapIndex = false;

					if ( loopEnabled ) {
						const normalizedIndex = getNormalizedIndex( targetSnapIndex );
						const middleIndex = getCentralIndexForNormalized( normalizedIndex );

						if ( targetSnapIndex !== middleIndex ) {
							scrollToSnapIndex( middleIndex, 'auto' );
						}
					}

					updateButtons();
				}, 120 );

				window.requestAnimationFrame( updateButtons );
			},
			{ passive: true }
		);

		window.addEventListener( 'resize', requestLayoutRefresh );
		section.addEventListener( 'mouseenter', requestLayoutRefresh );
		section.addEventListener( 'focusin', requestLayoutRefresh );

		if ( 'ResizeObserver' in window ) {
			const resizeObserver = new window.ResizeObserver( function () {
				requestLayoutRefresh();
			} );

			resizeObserver.observe( section );
			resizeObserver.observe( viewport );
		}

		initializeLayout();
		observedViewportWidth = Math.round( viewport.getBoundingClientRect().width );
	};

	const initAllUpsellsSections = function ( root ) {
		const scope = root || document;

		scope.querySelectorAll( '.cuw-cart-upsells' ).forEach( function ( section ) {
			initUpsellsSection( section );
		} );
	};

	const refreshAllUpsellsLayouts = function ( force ) {
		document.querySelectorAll( '.cuw-cart-upsells' ).forEach( function ( section ) {
			if ( 'function' === typeof section.cuwRefreshLayout ) {
				section.cuwRefreshLayout( !! force );

				return;
			}

			initUpsellsSection( section );
		} );
	};

		const getManagedRoots = function () {
			return Array.from( document.querySelectorAll( '[data-cuw-upsells-root]' ) );
		};

	const setRootsRefreshingState = function ( isRefreshing ) {
		getManagedRoots().forEach( function ( root ) {
			if ( isRefreshing ) {
				root.style.minHeight = root.offsetHeight + 'px';
				root.classList.add( 'is-refreshing' );

				return;
			}

			root.classList.remove( 'is-refreshing' );
			window.setTimeout( function () {
				root.style.minHeight = '';
			}, 220 );
		} );
	};

	const updateRootHtml = function ( selector, html ) {
		const currentRoots = Array.from( document.querySelectorAll( selector ) );

		if ( ! currentRoots.length ) {
			return;
		}

		const template = document.createElement( 'template' );

		template.innerHTML = ( html || '' ).trim();

		if ( ! template.content.firstElementChild ) {
			return;
		}

		const nextRoot = template.content.firstElementChild;

		currentRoots.forEach( function ( currentRoot ) {
			const currentHeight = currentRoot.offsetHeight;

			currentRoot.className = nextRoot.className;
			currentRoot.innerHTML = nextRoot.innerHTML;
			currentRoot.style.minHeight = currentHeight + 'px';
			currentRoot.classList.add( 'is-refreshing' );

			window.requestAnimationFrame( function () {
				window.requestAnimationFrame( function () {
					currentRoot.classList.remove( 'is-refreshing' );
					window.setTimeout( function () {
						currentRoot.style.minHeight = '';
					}, 220 );
				} );
			} );
		} );
	};

	let refreshRequest = null;
	let refreshQueued = false;
	let refreshTimer = null;

	const performCartSectionsRefresh = function () {
		if ( ! window.cuwFrontend || ! window.cuwFrontend.ajaxUrl || ! window.fetch ) {
			return;
		}

		if ( refreshRequest ) {
			refreshQueued = true;

			return;
		}

		const requestBody = new URLSearchParams();

		requestBody.set( 'action', 'cuw_refresh_cart_sections' );
		requestBody.set( 'nonce', window.cuwFrontend.nonce || '' );

		refreshRequest = window
			.fetch( window.cuwFrontend.ajaxUrl, {
				method: 'POST',
				credentials: 'same-origin',
				headers: {
					'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
				},
				body: requestBody.toString(),
			} )
				.then( function ( response ) {
					return response.json();
				} )
				.then( function ( response ) {
					if ( ! response || ! response.success || ! response.data ) {
						return;
					}

					updateRootHtml( '[data-cuw-upsells-root="cart"]', response.data.cart_upsells_html );
					updateRootHtml( '[data-cuw-upsells-root="mini-cart"]', response.data.mini_cart_upsells_html );
					initAllUpsellsSections( document );
					refreshAllUpsellsLayouts( true );
					window.setTimeout( function () {
						refreshAllUpsellsLayouts( true );
					}, 120 );
				} )
				.finally( function () {
					setRootsRefreshingState( false );
					refreshRequest = null;

					if ( refreshQueued ) {
						refreshQueued = false;
						window.clearTimeout( refreshTimer );
						refreshTimer = window.setTimeout( performCartSectionsRefresh, 30 );
					}
				} );
	};

	const scheduleCartSectionsRefresh = function ( delay ) {
		if ( ! window.cuwFrontend || ! window.cuwFrontend.ajaxUrl ) {
			return;
		}

		setRootsRefreshingState( true );
		window.clearTimeout( refreshTimer );
		refreshTimer = window.setTimeout( performCartSectionsRefresh, delay || 45 );
	};

	if ( window.jQuery ) {
		window
			.jQuery( document.body )
			.on( 'click', '.woocommerce-cart-form .remove, .woocommerce a.remove', function () {
				setRootsRefreshingState( true );
			} )
			.on( 'adding_to_cart', function () {
				setRootsRefreshingState( true );
			} )
			.on( 'added_to_cart removed_from_cart updated_wc_div updated_cart_totals applied_coupon removed_coupon', function () {
				scheduleCartSectionsRefresh( 45 );
			} )
			.on( 'wc_fragments_loaded wc_fragments_refreshed', function () {
				initAllUpsellsSections( document );
				refreshAllUpsellsLayouts( true );
				window.setTimeout( function () {
					refreshAllUpsellsLayouts( true );
				}, 120 );
			} );
	}

	if ( 'MutationObserver' in window && document.body ) {
		const mutationObserver = new window.MutationObserver( function ( mutations ) {
			mutations.forEach( function ( mutation ) {
				Array.from( mutation.addedNodes || [] ).forEach( function ( node ) {
					if ( ! node || 1 !== node.nodeType ) {
						return;
					}

					if ( node.matches && node.matches( '.cuw-cart-upsells' ) ) {
						initUpsellsSection( node );

						return;
					}

					if ( node.querySelector && node.querySelector( '.cuw-cart-upsells' ) ) {
						initAllUpsellsSections( node );
					}
				} );
			} );
		} );

		mutationObserver.observe( document.body, {
			childList: true,
			subtree: true,
		} );

	}

	initAllUpsellsSections( document );
} );
