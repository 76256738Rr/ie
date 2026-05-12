var maps = function () {
    var mapa;
    /** @type {ol.layer.Vector|null} Capa GeoJSON de escuelas (se sustituye en cada búsqueda). */
    var capaEscuelas = null;
    var chartResumen = null;
    var popupGlobal = new ol.Overlay({
        element: document.getElementById('popup')
        //autoPan: true,
    });

    var configurarFormulario = function () {
        $('select#maps_estado').select2({
            placeholder: "Seleccione un estado"
        });
        $('select#maps_municipio').select2({
            placeholder: "Seleccione un municipio",
            allowClear: true
        });
        $('select.maps-diag-filter').select2({
            width: '100%',
            allowClear: true,
            placeholder: 'Indistinto'
        });
        $('select.maps-curso-prodocente').select2({
            width: '100%',
            allowClear: true,
            placeholder: 'Indistinto'
        });
    }

    var estadoListener = function () {
        $('body').on('change', 'select#maps_estado', function () {
            var estadoVal = $(this).val();
            var $muni = $('select#maps_municipio');

            if (!estadoVal) {
                $muni.empty().val(null).trigger('change');
                return;
            }

            $.ajax({
                type: 'GET',
                dataType: 'json',
                headers: {'X-Requested-With': 'XMLHttpRequest'},
                url: Routing.generate('maps_municipio_findby_estado', {'estado': estadoVal}),
                beforeSend: function () {
                    $.blockUI({message: '<small>Cargando...</small>'});
                },
                success: function (data) {
                    var array = Array.isArray(data) ? data : [];
                    var cadena = '';
                    for (var i = 0; i < array.length; i++) {
                        var nombre = array[i].nombre;
                        if (nombre === undefined || nombre === null) {
                            continue;
                        }
                        nombre = $('<div/>').text(nombre).html();
                        cadena += '<option value="' + nombre + '">' + nombre + '</option>';
                    }
                    $muni.html(cadena).val(null).trigger('change');
                },
                error: function () {
                    $muni.empty().val(null).trigger('change');
                },
                complete: function () {
                    $.unblockUI();
                }
            });
        });
    }

    //-------------------------Inicio de los Estilos ------

    var colores = ['#00A8C6', '#C7F464', '#FF6B6B', '#C44D58', '#D1F2A5', '#EFFAB4', '#FFC48C', '#FF9F80', '#F56991,', '#4ECDC4', '#40C0CB', "#8FBE00"];

    var selectedStyle2 = new ol.style.Style({
        image: new ol.style.Circle({
            radius: 15,
            fill: new ol.style.Fill({
                color: 'rgba(150,150,200,0.6)'
            }),
            stroke: new ol.style.Stroke({
                color: 'rgba(20,30,100,0.8)',
                width: 3
            })
        })
    });

    var selectedStyle = new ol.style.Style({
        fill: new ol.style.Fill({
            color: 'rgba(97, 18, 35, 0.3)'
        }),
        stroke: new ol.style.Stroke({
            width: 2,
            color: 'rgba(97, 18, 35, 0.8)'
        }),
        image: new ol.style.Circle({
            fill: new ol.style.Fill({
                color: 'rgba(97, 18, 35, 0.5)'
            }),
            stroke: new ol.style.Stroke({
                width: 2,
                color: 'rgba(97, 18, 35, 0.8)'
            }),
            radius: 10
        })
    });

    var selectedTextStyleFunction = function (name) {
        return new ol.style.Style({
            text: new ol.style.Text({
                font: '14px helvetica,sans-serif',
                text: name,
                fill: new ol.style.Fill({
                    color: '#000'
                }),
                stroke: new ol.style.Stroke({
                    color: '#fff',
                    width: 2
                })
            })
        });
    };
    //-------------------------Fin de los Estilos ------


    var toNum = function (v) {
        if (v === null || v === undefined || v === '—') {
            return 0;
        }
        var n = parseFloat(String(v).replace(',', '.'));
        return isNaN(n) ? 0 : n;
    };

    var actualizarGraficaResumen = function (estadisticas) {
        var canvas = document.getElementById('maps_estadisticas_chart');
        if (!canvas || typeof Chart === 'undefined') {
            return;
        }
        var labels = [
            'Sin aulas', 'Sin aulas medios', 'Sin bibliotecas', 'Sin canchas',
            'Sin oficinas', 'Sin patio', 'Sin sanitarios', 'Con proyectos',
            'Sin agua potable', 'Sin drenaje', 'Sin energía', 'Sin internet', 'Sin teléfono'
        ];
        var keys = [
            'numero_aulas_gis', 'numero_aulas_medios_gis', 'numero_bibliotecas_gis', 'numero_canchas_deportivas_gis',
            'numero_oficinas_gis', 'numero_patio_gis', 'numero_sanitarios_gis', 'planteles_con_proyecto_gis',
            'planteles_sin_agua_potable_gis', 'planteles_sin_drenaje_gis', 'planteles_sin_energia_electrica_gis',
            'planteles_sin_internet_gis', 'planteles_sin_telefono_gis'
        ];
        var data = keys.map(function (k) {
            return toNum(estadisticas[k]);
        });
        var brand = '#611223';
        if (chartResumen) {
            chartResumen.destroy();
            chartResumen = null;
        }
        chartResumen = new Chart(canvas, {
            type: 'bar',
            data: {
                labels: labels,
                datasets: [{
                    label: 'Plantel(es)',
                    data: data,
                    backgroundColor: brand,
                    borderColor: brand,
                    borderWidth: 1,
                    borderRadius: 4
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { display: false },
                    title: {
                        display: true,
                        text: 'Resumen por indicador (última búsqueda)',
                        font: { size: 14 }
                    },
                    tooltip: {
                        callbacks: {
                            label: function (ctx) {
                                var val = ctx.parsed.y;
                                return (val != null ? val : 0) + ' plantel(es)';
                            }
                        }
                    }
                },
                scales: {
                    x: {
                        ticks: {
                            maxRotation: 55,
                            minRotation: 45,
                            autoSkip: false,
                            font: { size: 10 }
                        }
                    },
                    y: {
                        beginAtZero: true,
                        ticks: { precision: 0 }
                    }
                }
            }
        });
    };

    var crearMapa = function () {
        //Se crea una capa de tipo Raster(osm significa que el provedor es OpenStreetMaster)
        var capa_osm = new ol.layer.Tile({
            title: "OSM",
            name: "osm",
            type: 'base',
            visible: true,
            source: new ol.source.OSM()
        });

        mapa = new ol.Map({
            target: 'map',
            crossOriginKeyword: null,
            layers: [new ol.layer.Group({
                'title': 'Base maps',
                layers: [capa_osm]
            }),
            ],
            view: new ol.View({
                center: ol.proj.transform([-99.41, 25], 'EPSG:4326', 'EPSG:3857'),
                zoom: 5
            })
        });
        //Añadiendo una barra de desplazamiento al zoom
        mapa.addControl(new ol.control.ZoomSlider());
        mapa.addOverlay(popupGlobal);
    }

    var ajustarTamanoMapa = function () {
        if (mapa) {
            mapa.updateSize();
        }
    };

    var cargandoEscuelas = function () {
        $('body').on('submit', 'form#maps_form', function (evento) {
            evento.preventDefault();
            $.ajax({
                url: $(this).attr("action"),
                type: "POST",
                dataType: 'json',
                headers: {'X-Requested-With': 'XMLHttpRequest'},
                data: $(this).serialize(),
                beforeSend: function () {
                    $.blockUI({message: '<h1> Por favor espere...</h1>'});
                },
                complete: function () {
                    $.unblockUI();
                },
                success: function (xhrResponse) {
                    if (capaEscuelas !== null) {
                        mapa.removeLayer(capaEscuelas);
                        capaEscuelas = null;
                    }
                    var estadisticas = xhrResponse.estadistica || {};
                    $("span#numero_aulas").html(estadisticas.numero_aulas_gis != null ? estadisticas.numero_aulas_gis : '—');
                    $("span#numero_aulas_medios").html(estadisticas.numero_aulas_medios_gis != null ? estadisticas.numero_aulas_medios_gis : '—');
                    $("span#numero_bibliotecas").html(estadisticas.numero_bibliotecas_gis != null ? estadisticas.numero_bibliotecas_gis : '—');
                    $("span#numero_canchas_deportivas").html(estadisticas.numero_canchas_deportivas_gis != null ? estadisticas.numero_canchas_deportivas_gis : '—');
                    $("span#numero_oficinas").html(estadisticas.numero_oficinas_gis != null ? estadisticas.numero_oficinas_gis : '—');
                    $("span#numero_patio").html(estadisticas.numero_patio_gis != null ? estadisticas.numero_patio_gis : '—');
                    $("span#numero_sanitarios").html(estadisticas.numero_sanitarios_gis != null ? estadisticas.numero_sanitarios_gis : '—');
                    $("span#planteles_con_proyectos").html(estadisticas.planteles_con_proyecto_gis != null ? estadisticas.planteles_con_proyecto_gis : '—');
                    $("span#planteles_sin_agua").html(estadisticas.planteles_sin_agua_potable_gis != null ? estadisticas.planteles_sin_agua_potable_gis : '—');
                    $("span#planteles_sin_drenaje").html(estadisticas.planteles_sin_drenaje_gis != null ? estadisticas.planteles_sin_drenaje_gis : '—');
                    $("span#planteles_sin_energia").html(estadisticas.planteles_sin_energia_electrica_gis != null ? estadisticas.planteles_sin_energia_electrica_gis : '—');
                    $("span#planteles_sin_internet").html(estadisticas.planteles_sin_internet_gis != null ? estadisticas.planteles_sin_internet_gis : '—');
                    $("span#planteles_sin_telefono").html(estadisticas.planteles_sin_telefono_gis != null ? estadisticas.planteles_sin_telefono_gis : '—');
                    actualizarGraficaResumen(estadisticas);

                    var mapaGeoJson = xhrResponse.mapa;
                    if (mapaGeoJson == null || mapaGeoJson === '') {
                        toastr.error("No se pudo cargar el mapa.");
                        return;
                    }
                    mi_json = JSON.parse(mapaGeoJson);
                    if (mi_json.features == null || mi_json.features.length === 0) {
                        toastr.warning("No se encontraron escuelas para los filtros seleccionados.");
                        return;
                    }
                    var source = new ol.source.Vector({
                        loader: function (extent, resolution, projection) {
                            var format = new ol.format.GeoJSON();

                            var features = format.readFeatures(mapaGeoJson,
                                {featureProjection: projection});
                            source.addFeatures(features);
                        },
                        strategy: ol.loadingstrategy.bbox
                    });

                    capaEscuelas = new ol.layer.Vector({
                        source: source,
                    });
                    mapa.addLayer(capaEscuelas);
                    ajustarTamanoMapa();
                },
                error: function () {
                    //base.Error();
                }
            });
        });
    }

    //Almacena todos los puntos de coordenadas que han sido seleccionados
    var selectedFeatures = [];

    //Limpia todos los puntos de coordenadas que han sido seleccionados
    function unselectPreviousFeatures() {
        var i;
        for (i = 0; i < selectedFeatures.length; i++) {
            selectedFeatures[i].setStyle(null);
        }
        selectedFeatures = [];
    }

    //Escucha cuando se seleccione un nuevo punto de coordenada
    var escuchandoEventos = function () {
        //mapa.on('singleclick', function (evt) {
        mapa.on('pointermove', function (evt) {
            unselectPreviousFeatures();
            /*
              Tomo el valor actual del popup y lo oculto, a fin de que no se quede marcado si
              ya salio del elemento
             */
            var element = popupGlobal.getElement();
            $(element).popover('dispose');//Es el destroy de otras versiones de popover

            var feature = mapa.forEachFeatureAtPixel(evt.pixel, function (feature, layer) {
                // Aquí se puede filtrar la feature
                return feature;
            });

            //Si selecciona un marcador
            if (feature) {
                var cctt = feature.get('cctt');
                var coordinate = evt.coordinate;

                $.ajax({
                    url: Routing.generate('maps_findBycctt'),
                    type: "POST",
                    data: {"cctt": cctt},
                    beforeSend: function () {
                    },
                    complete: function () {
                    },
                    success: function (response) {
                        feature.setStyle([
                            selectedStyle
                        ]);
                        selectedFeatures.push(feature);

                        //Muevo el popup a las coordenadas del nuevo marcador
                        popupGlobal.setPosition(coordinate);
                        $(element).popover({
                            'placement': 'top',
                            'animation': false,
                            'html': true,
                            'content': response
                        });
                        //Muestro el popup
                        $(element).popover('show');
                    },
                    error: function () {
                        //base.Error();
                    }
                });
            }
        });
    }

    return {
        init: function () {
            $().ready(function () {
                    configurarFormulario();
                    crearMapa();
                    cargandoEscuelas();
                    escuchandoEventos();
                    estadoListener();
                    setTimeout(ajustarTamanoMapa, 200);
                    $(window).on('resize.mapsPage', ajustarTamanoMapa);
                    $('#collapseExample').on('shown.bs.collapse', function () {
                        if (chartResumen) {
                            chartResumen.resize();
                        }
                        ajustarTamanoMapa();
                    });
                }
            );
        }
    }
}();
