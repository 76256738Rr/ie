var diagnostico_plantel = function () {
    var table = null;
    var obj = null;

    var configurarDataTable = function () {
        table = $('table#diagnostico_entity_table').DataTable({
            "pagingType": "simple_numbers",
            "language": {
                url: datatable_url,
                "sEmptyTable":     "No hay diagnósticos que listar", searchPlaceholder: "identificador, fecha..."
            },
            columnDefs: [
                { targets: -1, orderable: false, searchable: false }
            ]
        });
    }

    var personalizarDataTableShow = function () {
        $('table[id^="kt_dpe_"][id$="_cde"]').each(function () {
            $(this).DataTable({
                "pagingType": "simple_numbers",
                "language": {
                    url: datatable_url
                }
            });
        });

        $('table[id^="kt_dpe_"][id$="_cea"]').each(function () {
            $(this).DataTable({
                "pagingType": "simple_numbers",
                "language": {
                    url: datatable_url
                }
            });
        });
    }

    function previewfile(evt) {
        var f = evt.target.files[0]; // FileList object
        var reader = new FileReader();
        var size=f.size;
        var name=f.name;
        $('button#file_chooser').attr('data-original-title',name);
        $('button#file_chooser').attr('title',name);
        $('span#nombre_archivo').html(name);
        $('button#file_chooser i').attr('class','fa fa-file');
    }

    var escucharArchivo = function () {
        $('body').on('click', 'button#file_chooser', function (evento) {
            $('input#diagnostico_plantel_file').click();
        });
        document.getElementById('diagnostico_plantel_file').addEventListener('change', previewfile, false);
    }

    var configurarFormulario = function () {
        $('select#diagnostico_plantel_proyecto').select2();
        $('select#diagnostico_plantel_idcondicionesAula').select2();
        $('select#diagnostico_plantel_idcondicionessanitarios').select2();
        $('select#diagnostico_plantel_idcondicionoficina').select2();
        $('select#diagnostico_plantel_idcondicionesbliblioteca').select2();
        $('select#diagnostico_plantel_idcondicionaulamedios').select2();
        $('select#diagnostico_plantel_idcondicionpatio').select2();
        $('select#diagnostico_plantel_idcondicioncanchasdeportivas').select2();
        $('select#diagnostico_plantel_idcondicionbarda').select2();
        $('select#diagnostico_plantel_idcondicionagua').select2();
        $('select#diagnostico_plantel_idcondiciondrenaje').select2();
        $('select#diagnostico_plantel_idcondicionenergia').select2();
        $('select#diagnostico_plantel_idcondiciontelefono').select2();
        $('select#diagnostico_plantel_idcondicioninternet').select2();
        var $fechaInput = $('input#diagnostico_plantel_fecha');
        if ($fechaInput.length && $fechaInput.closest('.d-none').length === 0) {
            $fechaInput.datepicker();
        }

        $("body form[name='diagnostico_plantel']").validate({
            rules: {
                'diagnostico_plantel[fecha]': {required: true},
                'diagnostico_plantel[numeroaulas]': {required: true},
                'diagnostico_plantel[numerosanitarios]': {required: true},
                'diagnostico_plantel[idcondicionesAula]': {required: true},
                'diagnostico_plantel[idcondicionessanitarios]': {required: true},
                'diagnostico_plantel[numerooficinas]': {required: true},
                'diagnostico_plantel[idcondicionoficina]': {required: true},
                'diagnostico_plantel[numerobibliotecas]': {required: true},
                'diagnostico_plantel[idcondicionesbliblioteca]': {required: true},
                'diagnostico_plantel[numeroaulasmedios]': {required: true},
                'diagnostico_plantel[idcondicionaulamedios]': {required: true},
                'diagnostico_plantel[numeropatio]': {required: true},
                'diagnostico_plantel[idcondicionpatio]': {required: true},
                'diagnostico_plantel[numerocanchasdeportivas]': {required: true},
                'diagnostico_plantel[idcondicioncanchasdeportivas]': {required: true},
                'diagnostico_plantel[numerobarda]': {required: true},
                'diagnostico_plantel[idcondicionbarda]': {required: true},
                'diagnostico_plantel[idcondicionagua]': {required: true},
                'diagnostico_plantel[idcondiciondrenaje]': {required: true},
                'diagnostico_plantel[idcondicionenergia]': {required: true},
                'diagnostico_plantel[idcondiciontelefono]': {required: true},
                'diagnostico_plantel[idcondicioninternet]': {required: true},
                'diagnostico_plantel[numerolaboratorios]': {required: false, number: true, min: 0, max: 999},
                'diagnostico_plantel[numaulascomputo]': {required: false, number: true, min: 0, max: 999},
                'diagnostico_plantel[numjequipocomputo]': {required: false, number: true, min: 0, max: 9999},
            }
        });
    }

    var addEditAction = function () {
        $('body').on('submit', 'form#diagnostico_plantel', function (evento) {
            evento.preventDefault();
            var padre = $(this).parent();
            var l = Ladda.create(document.querySelector('.ladda-button'));
            $.ajax({
                url: $(this).attr("action"),
                type: "POST",
                data: new FormData(this), //para enviar el formulario hay que serializarlo
                contentType: false,
                cache: false,
                processData:false,
                beforeSend: function () {
                    l.start();
                },
                complete: function () {
                    l.stop();
                },
                success: function (data) {
                    if (data['error']) {
                        padre.html(data['form']);
                        configurarFormulario();
                    }
                    else
                        document.location.href=data['url'];
                },
                error: function () {
                    //base.Error();
                }
            });
        });
    }

    var eliminar = function () {
        $('body').on('click', 'a.eliminar_diagonostico_plantel', function (evento) {
            evento.preventDefault();
            var link = $(this).attr('data-href');
            var token = $(this).attr('data-csrf');
            $('div#basicmodal').modal('hide');

            bootbox.confirm({
                title: 'Eliminar diagnóstico plantel',
                message: '¿Está seguro que desea eliminar este diagnóstico plantel?',
                buttons: {
                    confirm: {
                        label: 'Si, estoy seguro',
                        className: 'btn-sm btn-primary'
                    },
                    cancel: {
                        label: 'Cancelar',
                        className: 'btn-sm btn-secondary'
                    }
                },
                callback: function (result) {
                    if (result == true)
                        $.ajax({
                            type: 'get',
                            url: link,
                            data: {
                                _token: token
                            },
                            beforeSend: function () {
                                $.blockUI({ message: '<h1> Por favor espere...</h1>' });
                            },
                            complete: function () {
                                $.unblockUI();
                            },
                            success: function (data) {
                                document.location.href=data['url'];
                            },
                            error: function () {
                                //base.Error();
                            }
                        });
                }
            });
        });
    }


    return {
        index: function () {
            $().ready(function () {
                    configurarDataTable();
                }
            );
        },
        addEdit: function () {
            $().ready(function () {
                addEditAction();
                configurarFormulario();
                escucharArchivo();
                }
            );
        },
        show: function () {
            $().ready(function () {
                personalizarDataTableShow();
                eliminar();
                }
            );
        }
    }
}();