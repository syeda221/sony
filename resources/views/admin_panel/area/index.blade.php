@extends('admin_panel.layout.app')
@section('content')
    <div class="main-content">
        <div class="main-content-inner">
            <div class="container">
                <div class="row">
                    <div class="col-lg-12">
                        <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
                            <div>
                                <h3 class="font-weight-bold mb-2">Area Management</h3>
                                <div class="btn-group btn-group-sm" role="group" aria-label="Location Navigation">
                                    <a href="{{ route('province.index') }}" class="btn btn-outline-primary">
                                        <i class="fas fa-map mr-1"></i> Provinces
                                    </a>
                                    <a href="{{ route('cities.index') }}" class="btn btn-outline-primary">
                                        <i class="fas fa-city mr-1"></i> Cities
                                    </a>
                                    <a href="{{ route('areas.index') }}" class="btn btn-primary">
                                        <i class="fas fa-map-pin mr-1"></i> Areas
                                    </a>
                                </div>
                            </div>
                            <button type="button" class="btn btn-primary" data-toggle="modal" data-target="#createModal" id="reset">
                                <i class="fas fa-plus mr-1"></i> Add Area
                            </button>
                        </div>

                        <div class="border mt-1 shadow-sm rounded" style="background-color: white;">
                            <div class="col-lg-12 m-auto">
                                <div class="table-responsive mt-4 mb-4">
                                    <table id="default-datatable" class="table table-bordered table-striped">
                                        <thead class="text-center">
                                            <tr>
                                                <th class="text-center" style="width: 80px;">Id</th>
                                                <th class="text-center">Area Name</th>
                                                <th class="text-center">City</th>
                                                <th class="text-center">Province</th>
                                                <th class="text-center" style="width: 160px;">Action</th>
                                            </tr>
                                        </thead>
                                        <tbody class="text-center">
                                            @foreach ($areas as $area)
                                                <tr id="row-{{ $area->id }}">
                                                    <td class="id align-middle">{{ $area->id }}</td>
                                                    <td class="name align-middle font-weight-bold text-left px-3">{{ $area->name }}</td>
                                                    <td class="city align-middle">{{ $area->city_name ?: ($area->city->name ?? '-') }}</td>
                                                    <td class="province align-middle">{{ $area->province ?: ($area->city->province ?? '-') }}</td>
                                                    <td class="align-middle text-center">
                                                        <button type="button" class="btn btn-sm btn-info edit-btn" data-id="{{ $area->id }}">
                                                            <i class="fas fa-edit"></i> Edit
                                                        </button>
                                                        <a href="{{ route('areas.delete', $area->id) }}" class="btn btn-sm btn-danger delete-btn" data-id="{{ $area->id }}" data-url="{{ route('areas.delete', $area->id) }}">
                                                            <i class="fas fa-trash"></i> Delete
                                                        </a>
                                                    </td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>

                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- CREATE MODAL -->
    <div class="modal fade" id="createModal" tabindex="-1" aria-labelledby="createModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <form class="myform" action="{{ route('areas.store') }}" method="POST">
                @csrf
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title font-weight-bold" id="createModalLabel">Add Area</h5>
                        <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                            <span aria-hidden="true">&times;</span>
                        </button>
                    </div>
                    <div class="modal-body">
                        <div class="form-group mb-3">
                            <label class="form-label font-weight-bold">Province</label>
                            <select name="province" id="create_province" class="form-control">
                                <option value="">-- All Provinces --</option>
                                @foreach ($provinces as $prov)
                                    <option value="{{ $prov->name }}">{{ $prov->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="form-group mb-3">
                            <label class="form-label font-weight-bold">City <span class="text-danger">*</span></label>
                            <select name="city_id" id="create_city_id" class="form-control" required>
                                <option value="">-- Select City --</option>
                                @foreach ($cities as $c)
                                    <option value="{{ $c->id }}" data-province="{{ $c->province }}">{{ $c->name }}{{ $c->province ? ' (' . $c->province . ')' : '' }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="form-group mb-3">
                            <label class="form-label font-weight-bold">Area Name <span class="text-danger">*</span></label>
                            <input type="text" name="name" class="form-control" placeholder="e.g. Model Town, Gulberg" required />
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-dismiss="modal">Close</button>
                        <button type="submit" class="btn btn-primary save-btn">
                            <i class="fas fa-save mr-1"></i> Save
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <!-- EDIT MODAL -->
    <div class="modal fade" id="editModal" tabindex="-1" aria-labelledby="editModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <form class="editform" action="{{ route('areas.store') }}" method="POST">
                @csrf
                <input type="hidden" name="edit_id" id="edit_id" />
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title font-weight-bold" id="editModalLabel">Edit Area</h5>
                        <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                            <span aria-hidden="true">&times;</span>
                        </button>
                    </div>
                    <div class="modal-body">
                        <div class="form-group mb-3">
                            <label class="form-label font-weight-bold">Province</label>
                            <select name="province" id="edit_province" class="form-control">
                                <option value="">-- All Provinces --</option>
                                @foreach ($provinces as $prov)
                                    <option value="{{ $prov->name }}">{{ $prov->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="form-group mb-3">
                            <label class="form-label font-weight-bold">City <span class="text-danger">*</span></label>
                            <select name="city_id" id="edit_city_id" class="form-control" required>
                                <option value="">-- Select City --</option>
                                @foreach ($cities as $c)
                                    <option value="{{ $c->id }}" data-province="{{ $c->province }}">{{ $c->name }}{{ $c->province ? ' (' . $c->province . ')' : '' }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="form-group mb-3">
                            <label class="form-label font-weight-bold">Area Name <span class="text-danger">*</span></label>
                            <input type="text" name="name" class="form-control" id="edit_name" required />
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-dismiss="modal">Close</button>
                        <button type="submit" class="btn btn-primary save-btn">
                            <i class="fas fa-sync-alt mr-1"></i> Update
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <!-- SCRIPTS -->
    <script src="{{ asset('assets/js/jquery.min.js') }}"></script>
    <script>
        $('.modal').on('hide.bs.modal', function () {
            if (document.activeElement) {
                document.activeElement.blur();
            }
        });

        function filterCitiesByProvince($provinceSelect, $citySelect) {
            var prov = ($provinceSelect.val() || '').trim();
            var currentVal = $citySelect.val();
            $citySelect.find('option').each(function() {
                var val = $(this).val();
                if (!val) {
                    $(this).show();
                    return;
                }
                var optProv = ($(this).data('province') || '').trim();
                if (!prov || optProv === prov) {
                    $(this).show();
                } else {
                    $(this).hide();
                    if (val === currentVal) {
                        $citySelect.val('');
                    }
                }
            });
        }

        $(document).ready(function() {
            if (!$.fn.DataTable.isDataTable('#default-datatable')) {
                $('#default-datatable').DataTable({
                    pageLength: 10,
                    lengthMenu: [5, 10, 25, 50],
                    order: [[0, 'desc']]
                });
            }

            $('#create_province').on('change', function() {
                filterCitiesByProvince($('#create_province'), $('#create_city_id'));
            });

            $('#edit_province').on('change', function() {
                filterCitiesByProvince($('#edit_province'), $('#edit_city_id'));
            });

            // Auto-sync province when a city is selected
            $('#create_city_id').on('change', function() {
                var prov = $(this).find(':selected').data('province') || '';
                if (prov && !$('#create_province').val()) {
                    $('#create_province').val(prov);
                }
            });

            $('#edit_city_id').on('change', function() {
                var prov = $(this).find(':selected').data('province') || '';
                if (prov && !$('#edit_province').val()) {
                    $('#edit_province').val(prov);
                }
            });

            // CREATE FORM
            $('.myform').submit(function(e) {
                e.preventDefault();
                var form = this;
                var formData = new FormData(form);
                var url = $(form).attr('action');
                var submitBtn = $(form).find('.save-btn');
                submitBtn.prop('disabled', true);

                $.ajax({
                    type: 'POST',
                    url: url,
                    data: formData,
                    contentType: false,
                    processData: false,
                    success: function(res) {
                        $('#createModal').modal('hide');
                        Swal.fire({
                            icon: 'success',
                            title: 'Success!',
                            text: res.message || 'Area created successfully.',
                            timer: 1500,
                            showConfirmButton: false
                        }).then(() => location.reload());
                    },
                    error: function(xhr) {
                        submitBtn.prop('disabled', false);
                        var errorMsg = 'Failed to save area.';
                        if (xhr.responseJSON && xhr.responseJSON.errors) {
                            var firstKey = Object.keys(xhr.responseJSON.errors)[0];
                            errorMsg = xhr.responseJSON.errors[firstKey][0];
                        } else if (xhr.responseJSON && xhr.responseJSON.message) {
                            errorMsg = xhr.responseJSON.message;
                        }
                        Swal.fire('Error', errorMsg, 'error');
                    }
                });
            });

            // EDIT MODAL DATA
            $(document).on('click', '.edit-btn', function() {
                var id = $(this).data('id');
                var url = "{{ url('areas/edit') }}/" + id;
                $.get(url, function(res) {
                    $('#edit_id').val(res.id);
                    $('#edit_name').val(res.name);
                    $('#edit_province').val(res.province || '');
                    filterCitiesByProvince($('#edit_province'), $('#edit_city_id'));
                    $('#edit_city_id').val(res.city_id || '');
                    $('#editModal').modal('show');
                }).fail(function() {
                    Swal.fire('Error', 'Unable to fetch area details.', 'error');
                });
            });

            // EDIT FORM
            $('.editform').submit(function(e) {
                e.preventDefault();
                var form = this;
                var formData = new FormData(form);
                var url = $(form).attr('action');
                var submitBtn = $(form).find('.save-btn');
                submitBtn.prop('disabled', true);

                $.ajax({
                    type: 'POST',
                    url: url,
                    data: formData,
                    contentType: false,
                    processData: false,
                    success: function(res) {
                        $('#editModal').modal('hide');
                        Swal.fire({
                            icon: 'success',
                            title: 'Updated!',
                            text: res.message || 'Area updated successfully.',
                            timer: 1500,
                            showConfirmButton: false
                        }).then(() => location.reload());
                    },
                    error: function(xhr) {
                        submitBtn.prop('disabled', false);
                        var errorMsg = 'Failed to update area.';
                        if (xhr.responseJSON && xhr.responseJSON.errors) {
                            var firstKey = Object.keys(xhr.responseJSON.errors)[0];
                            errorMsg = xhr.responseJSON.errors[firstKey][0];
                        } else if (xhr.responseJSON && xhr.responseJSON.message) {
                            errorMsg = xhr.responseJSON.message;
                        }
                        Swal.fire('Error', errorMsg, 'error');
                    }
                });
            });

            // DELETE FUNCTION
            $(document).on('click', '.delete-btn', function(e) {
                e.preventDefault();
                e.stopPropagation();
                var id = $(this).data('id');
                var url = $(this).data('url');
                Swal.fire({
                    title: 'Are you sure?',
                    text: "Are you sure you want to delete this area? This action cannot be undone.",
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonColor: '#d33',
                    cancelButtonColor: '#3085d6',
                    confirmButtonText: 'Yes, delete it!'
                }).then((result) => {
                    if (result.isConfirmed) {
                        $.ajax({
                            type: 'GET',
                            url: url,
                            headers: {
                                'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                            },
                            success: function(res) {
                                $('#row-' + id).fadeOut(300, function() {
                                    $(this).remove();
                                });
                                Swal.fire({
                                    icon: 'success',
                                    title: 'Deleted!',
                                    text: 'Area has been deleted successfully.',
                                    timer: 1500,
                                    showConfirmButton: false
                                });
                            },
                            error: function() {
                                Swal.fire('Error', 'Failed to delete area.', 'error');
                            }
                        });
                    }
                });
            });
        });
    </script>
@endsection
